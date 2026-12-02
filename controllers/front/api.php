<?php
/**
 * kkiapay - PrestaShop payment module
 *
 * Return URL of the kkiapay widget. An order is only created after the transaction
 * has been verified server-side with the kkiapay status API.
 *
 * @author    kkiapay <support.dev@kkiapay.me>
 * @copyright kkiapay
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class KkiapayApiModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    /** @var Kkiapay */
    public $module;

    public function postProcess()
    {
        $cart = $this->context->cart;

        if (!Validate::isLoadedObject($cart) || $cart->id_customer == 0 || $cart->id_address_delivery == 0
            || $cart->id_address_invoice == 0 || !$this->module->active || !$this->module->isConfigured()) {
            Tools::redirect($this->context->link->getPageLink('order', true, null, ['step' => 1]));
        }

        $customer = new Customer((int) $cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect($this->context->link->getPageLink('order', true, null, ['step' => 1]));
        }

        // Double callback (widget redirect + manual redirect): send the shopper to the existing order.
        if ($cart->OrderExists()) {
            $orderId = (int) Order::getIdByCartId((int) $cart->id);
            $order = new Order($orderId);
            if (Validate::isLoadedObject($order) && $order->module === $this->module->name
                && (int) $order->id_customer === (int) $customer->id) {
                $this->redirectToConfirmation($cart, $order->id, $customer);
            }
            Tools::redirect($this->context->link->getPageLink('order', true, null, ['step' => 1]));
        }

        $currency = new Currency((int) $cart->id_currency);
        if (!$this->module->isCurrencySupported($currency)) {
            $this->fail($this->module->l('Devise non prise en charge par kkiapay.', 'api'));
        }

        $transactionId = (string) Tools::getValue('transaction_id');
        $total = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $expected = (int) round($total);

        list($result, $response) = $this->module->getApiClient()->checkTransaction($transactionId, $expected, (int) $cart->id);

        if ($result === KkiapayApiClient::RESULT_PENDING) {
            $this->fail($this->module->l('Votre paiement est encore en cours de traitement chez kkiapay. Réessayez dans quelques instants ou contactez-nous.', 'api'));
        } elseif ($result === KkiapayApiClient::RESULT_UNREACHABLE) {
            PrestaShopLogger::addLog('kkiapay: transaction ' . pSQL($transactionId) . ' could not be verified (API unreachable)', 2, null, 'Cart', (int) $cart->id, true);
            $this->fail($this->module->l('Impossible de vérifier votre paiement pour le moment. Si vous avez été débité, contactez-nous avec votre référence de transaction.', 'api'));
        } elseif ($result !== KkiapayApiClient::RESULT_OK) {
            PrestaShopLogger::addLog('kkiapay: transaction ' . pSQL($transactionId) . ' rejected (' . $result . ')', 2, null, 'Cart', (int) $cart->id, true);
            $this->fail($this->module->l('Le paiement n\'a pas pu être validé.', 'api'));
        }

        $paidAmount = (int) round((float) $response['amount']);

        // One kkiapay transaction can pay for one cart only (blocks replays).
        if (!$this->module->reserveTransaction($transactionId, (int) $cart->id, $paidAmount)) {
            PrestaShopLogger::addLog('kkiapay: transaction ' . pSQL($transactionId) . ' already used', 3, null, 'Cart', (int) $cart->id, true);
            $this->fail($this->module->l('Cette transaction a déjà été utilisée.', 'api'));
        }

        try {
            $this->module->validateOrder(
                (int) $cart->id,
                (int) Configuration::get('PS_OS_PAYMENT'),
                $total,
                $this->module->displayName,
                'kkiapay transaction: ' . $transactionId,
                ['transaction_id' => $transactionId],
                (int) $currency->id,
                false,
                $customer->secure_key
            );
        } catch (Exception $e) {
            $this->module->releaseTransaction($transactionId);
            PrestaShopLogger::addLog('kkiapay: validateOrder failed for transaction ' . pSQL($transactionId) . ': ' . $e->getMessage(), 3, null, 'Cart', (int) $cart->id, true);
            $this->fail($this->module->l('Votre paiement a été reçu mais la commande n\'a pas pu être créée. Contactez-nous avec votre référence de transaction.', 'api'));
        }

        $this->module->attachOrderToTransaction($transactionId, (int) $this->module->currentOrder);
        $this->redirectToConfirmation($cart, (int) $this->module->currentOrder, $customer);
    }

    private function redirectToConfirmation(Cart $cart, $orderId, Customer $customer)
    {
        Tools::redirect($this->context->link->getPageLink('order-confirmation', true, null, [
            'id_cart' => (int) $cart->id,
            'id_module' => (int) $this->module->id,
            'id_order' => (int) $orderId,
            'key' => $customer->secure_key,
        ]));
    }

    private function fail($message)
    {
        $this->errors[] = $message;
        $this->redirectWithNotifications($this->context->link->getPageLink('order', true, null, ['step' => 4]));
    }
}
