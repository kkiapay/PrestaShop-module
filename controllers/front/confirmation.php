<?php
/**
 * kkiapay - PrestaShop payment module
 *
 * Displays the payment summary and opens the kkiapay widget.
 *
 * @author    kkiapay <support.dev@kkiapay.me>
 * @copyright kkiapay
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class KkiapayConfirmationModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    /** @var Kkiapay */
    public $module;

    public function initContent()
    {
        parent::initContent();

        $cart = $this->context->cart;
        if (!Validate::isLoadedObject($cart) || $cart->id_customer == 0 || $cart->id_address_delivery == 0
            || $cart->id_address_invoice == 0 || !$this->module->active || !$this->module->isConfigured()) {
            Tools::redirect($this->context->link->getPageLink('order', true, null, ['step' => 1]));
        }

        $customer = new Customer((int) $cart->id_customer);
        $currency = new Currency((int) $cart->id_currency);
        if (!Validate::isLoadedObject($customer) || !$this->module->isCurrencySupported($currency)) {
            Tools::redirect($this->context->link->getPageLink('order', true, null, ['step' => 1]));
        }

        $price = (int) round((float) $cart->getOrderTotal(true, Cart::BOTH));
        $position = (string) Configuration::get('KKIAPAY_POSITION');

        // Only public data goes to the browser. The private key and secret never leave the server.
        $widget = [
            'key' => (string) Configuration::get('KKIAPAY_PUBLIC'),
            'amount' => $price,
            'sandbox' => (string) Configuration::get('KKIAPAY_CHECKBOX') === '1',
            'name' => trim($customer->firstname . ' ' . $customer->lastname),
            'email' => (string) $customer->email,
            'position' => in_array($position, ['left', 'center', 'right'], true) ? $position : 'center',
            'theme' => (string) Configuration::get('KKIAPAY_COLOR'),
            'sdk' => 'prestashop',
            // Returned by the status API as "state": lets the server bind the transaction to this cart.
            'data' => ['cart_id' => (int) $cart->id, 'sdk' => 'prestashop'],
        ];

        $this->context->smarty->assign([
            'num_cart' => (int) $cart->id,
            'moyen_payment' => $this->module->displayName,
            'date' => $cart->date_add,
            'price' => $price,
            'kkiapay_widget_json' => json_encode($widget, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
            'kkiapay_return_url_json' => json_encode(
                $this->context->link->getModuleLink('kkiapay', 'api', [], true),
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
            ),
        ]);

        $this->setTemplate('module:kkiapay/views/templates/admin/hook/front/api/payment_execution.tpl');
    }
}
