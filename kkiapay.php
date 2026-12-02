<?php
/**
 * kkiapay - PrestaShop payment module
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 *
 * @author    kkiapay <support.dev@kkiapay.me>
 * @copyright kkiapay
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */

use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/KkiapayApiClient.php';

class Kkiapay extends PaymentModule
{
    const TABLE = 'kkiapay_transaction';
    /** Single hosted kkiapay logo (no image shipped with the module). */
    const LOGO_URL = 'https://kkiapay.me/wp-content/uploads/2024/04/cropped-favicon-kkiapay-270x270.png';

    /** @var string[] */
    public $limited_currencies = ['XOF'];

    public function __construct()
    {
        $this->name = 'kkiapay';
        $this->tab = 'payments_gateways';
        $this->version = '2.0.0';
        $this->author = 'kkiapay';
        $this->need_instance = 0;
        $this->module_key = 'eea9595b905b3279e130609bea3c0c9e';
        $this->bootstrap = true;
        // PrestaShop 8.2 (security-maintained branch) and PrestaShop 9.x.
        $this->ps_versions_compliancy = ['min' => '8.2.0', 'max' => '9.99.99'];
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';

        parent::__construct();

        $this->displayName = $this->l('kkiapay');
        $this->description = $this->l('kkiapay permet aux entreprises de recevoir des paiements en toute sécurité via de l\'argent mobile, une carte de crédit ou un compte bancaire.');
    }

    public function install()
    {
        Configuration::updateValue('KKIAPAY_CHECKBOX', '0');

        return parent::install()
            && $this->installDb()
            && $this->registerHook('displayHeader')
            && $this->registerHook('paymentOptions');
    }

    public function uninstall()
    {
        foreach (['KKIAPAY_PUBLIC', 'KKIAPAY_PRIVATE', 'KKIAPAY_SECRET', 'KKIAPAY_COLOR', 'KKIAPAY_CHECKBOX', 'KKIAPAY_POSITION', 'KKIAPAY_LIVE_MODE'] as $key) {
            Configuration::deleteByName($key);
        }

        // The transaction table is kept on purpose: it prevents replaying old transactions after a reinstall.
        return parent::uninstall();
    }

    public function installDb()
    {
        return (bool) Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
                `id_kkiapay_transaction` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `transaction_id` VARCHAR(64) NOT NULL,
                `id_cart` INT UNSIGNED NOT NULL,
                `id_order` INT UNSIGNED NOT NULL DEFAULT 0,
                `amount` INT UNSIGNED NOT NULL DEFAULT 0,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_kkiapay_transaction`),
                UNIQUE KEY `transaction_id` (`transaction_id`),
                KEY `id_cart` (`id_cart`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;'
        );
    }

    /**
     * @return KkiapayApiClient
     */
    public function getApiClient()
    {
        return new KkiapayApiClient(
            Configuration::get('KKIAPAY_PUBLIC'),
            Configuration::get('KKIAPAY_PRIVATE'),
            Configuration::get('KKIAPAY_SECRET'),
            (string) Configuration::get('KKIAPAY_CHECKBOX') === '1'
        );
    }

    /**
     * Atomically records that a kkiapay transaction has been consumed by a cart.
     * Returns false if the transaction was already used (replay attempt or double callback).
     */
    public function reserveTransaction($transactionId, $cartId, $amount)
    {
        return (bool) Db::getInstance()->execute(
            'INSERT IGNORE INTO `' . _DB_PREFIX_ . self::TABLE . '` (`transaction_id`, `id_cart`, `amount`, `date_add`)
             VALUES (\'' . pSQL($transactionId) . '\', ' . (int) $cartId . ', ' . (int) $amount . ', NOW())'
        ) && Db::getInstance()->Affected_Rows() === 1;
    }

    public function releaseTransaction($transactionId)
    {
        Db::getInstance()->delete(self::TABLE, '`transaction_id` = \'' . pSQL($transactionId) . '\' AND `id_order` = 0');
    }

    public function attachOrderToTransaction($transactionId, $orderId)
    {
        Db::getInstance()->update(self::TABLE, ['id_order' => (int) $orderId], '`transaction_id` = \'' . pSQL($transactionId) . '\'');
    }

    public function isConfigured()
    {
        return Configuration::get('KKIAPAY_PUBLIC') && Configuration::get('KKIAPAY_PRIVATE') && Configuration::get('KKIAPAY_SECRET');
    }

    public function isCurrencySupported(Currency $currency)
    {
        return in_array($currency->iso_code, $this->limited_currencies, true);
    }

    public function hookPaymentOptions($params)
    {
        if (!$this->active || !$this->isConfigured()) {
            return [];
        }

        $currency = new Currency((int) $params['cart']->id_currency);
        if (!$this->isCurrencySupported($currency)) {
            return [];
        }

        $paymentForm = $this->fetch('module:kkiapay/views/templates/admin/hook/front/api/payment.tpl');

        $option = new PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText($this->l('Payez par Mobile Money et par Carte Bancaire (kkiapay)'))
            ->setAdditionalInformation($paymentForm)
            ->setAction($this->context->link->getModuleLink($this->name, 'confirmation', [], true))
            ->setLogo(self::LOGO_URL);

        return [$option];
    }

    public function hookDisplayHeader()
    {
        // Only the checkout lists payment options.
        if (!isset($this->context->controller->php_self) || $this->context->controller->php_self !== 'order') {
            return;
        }
        $this->context->controller->registerStylesheet('module-kkiapay-front', 'modules/' . $this->name . '/views/css/front.css');
    }

    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submit' . $this->name)) {
            $public = trim((string) Tools::getValue('KKIAPAY_PUBLIC'));
            $private = trim((string) Tools::getValue('KKIAPAY_PRIVATE'));
            $secret = trim((string) Tools::getValue('KKIAPAY_SECRET'));
            $color = trim((string) Tools::getValue('KKIAPAY_COLOR'));
            $sandbox = (string) Tools::getValue('KKIAPAY_CHECKBOX') === '1' ? '1' : '0';
            $position = (string) Tools::getValue('KKIAPAY_POSITION');

            $keyPattern = '/^[A-Za-z0-9_-]+$/';
            $errors = [];
            if (!preg_match($keyPattern, $public)) {
                $errors[] = $this->l('Clé publique invalide');
            }
            // Private key and secret are write-only: an empty field keeps the stored value.
            if ($private !== '' && !preg_match($keyPattern, $private)) {
                $errors[] = $this->l('Clé privée invalide');
            }
            if ($secret !== '' && !preg_match('/^[\x21-\x7E]+$/', $secret)) {
                $errors[] = $this->l('Secret invalide');
            }
            if ($color !== '' && !preg_match('/^#?[0-9A-Fa-f]{3,8}$/', $color)) {
                $errors[] = $this->l('Couleur invalide');
            }
            if (!in_array($position, ['left', 'center', 'right'], true)) {
                $position = 'center';
            }

            if ($errors) {
                $output .= $this->displayError(implode('<br>', $errors));
            } else {
                Configuration::updateValue('KKIAPAY_PUBLIC', $public);
                if ($private !== '') {
                    Configuration::updateValue('KKIAPAY_PRIVATE', $private);
                }
                if ($secret !== '') {
                    Configuration::updateValue('KKIAPAY_SECRET', $secret);
                }
                Configuration::updateValue('KKIAPAY_COLOR', $color);
                Configuration::updateValue('KKIAPAY_CHECKBOX', $sandbox);
                Configuration::updateValue('KKIAPAY_POSITION', $position);
                $output .= $this->displayConfirmation($this->l('Paramètres mis à jour'));
            }
        }

        if (!$this->isConfigured()) {
            $output .= $this->displayWarning($this->l('Les clés publique, privée et secrète sont obligatoires : sans elles, aucun paiement ne peut être vérifié et le moyen de paiement reste masqué.'));
        }

        return $output . $this->displayForm();
    }

    public function displayForm()
    {
        $positions = [
            ['id_option' => 'right', 'name' => $this->l('A droite de la page')],
            ['id_option' => 'center', 'name' => $this->l('Au Centre de la page')],
            ['id_option' => 'left', 'name' => $this->l('A Gauche de la page')],
        ];
        $keysHelp = $this->l('Obtenez vos clés d\'API sur le dashboard kkiapay dans la section Développeurs');
        $writeOnlyHelp = $this->l('Laissez vide pour conserver la valeur enregistrée.');

        $fieldsForm = [];
        $fieldsForm[0]['form'] = [
            'legend' => ['title' => $this->l('Paramètres')],
            'input' => [
                [
                    'type' => 'switch',
                    'label' => $this->l('Activez le mode test'),
                    'desc' => $this->l('Configurez sur oui pour mettre en environnement sandbox'),
                    'name' => 'KKIAPAY_CHECKBOX',
                    'is_bool' => true,
                    'values' => [
                        ['id' => 'active_on', 'value' => '1', 'label' => $this->trans('Enabled', [], 'Admin.Global')],
                        ['id' => 'active_off', 'value' => '0', 'label' => $this->trans('Disabled', [], 'Admin.Global')],
                    ],
                ],
                [
                    'col' => '6',
                    'type' => 'text',
                    'label' => $this->l('Clé publique'),
                    'name' => 'KKIAPAY_PUBLIC',
                    'desc' => $keysHelp,
                    'required' => true,
                ],
                [
                    'col' => '6',
                    'type' => 'password',
                    'label' => $this->l('Clé privée'),
                    'name' => 'KKIAPAY_PRIVATE',
                    'desc' => $keysHelp . ' ' . $writeOnlyHelp,
                    'required' => true,
                ],
                [
                    'col' => '6',
                    'type' => 'password',
                    'label' => $this->l('Secret'),
                    'name' => 'KKIAPAY_SECRET',
                    'desc' => $keysHelp . ' ' . $writeOnlyHelp,
                    'required' => true,
                ],
                [
                    'col' => '6',
                    'type' => 'text',
                    'label' => $this->l('Couleur du widget kkiapay'),
                    'name' => 'KKIAPAY_COLOR',
                    'desc' => $this->l('Paramétrez la couleur de la fenêtre kkiapay. Pour une meilleure harmonisation, utilisez la couleur dominante de votre site ou laissez vide.'),
                ],
                [
                    'type' => 'select',
                    'label' => $this->l('Disposition du widget kkiapay'),
                    'name' => 'KKIAPAY_POSITION',
                    'desc' => $this->l('Utilisez cette option pour contrôler l\'endroit où la fenêtre kkiapay devrait s\'afficher sur votre site'),
                    'options' => ['query' => $positions, 'id' => 'id_option', 'name' => 'name'],
                ],
            ],
            'submit' => [
                'title' => $this->l('Sauvegarder'),
                'class' => 'btn btn-default pull-right',
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->title = $this->displayName;
        $helper->show_toolbar = false;
        $helper->submit_action = 'submit' . $this->name;

        $helper->fields_value = [
            'KKIAPAY_PUBLIC' => Configuration::get('KKIAPAY_PUBLIC'),
            // Never print stored secrets back into the page.
            'KKIAPAY_PRIVATE' => '',
            'KKIAPAY_SECRET' => '',
            'KKIAPAY_COLOR' => Configuration::get('KKIAPAY_COLOR'),
            'KKIAPAY_CHECKBOX' => Configuration::get('KKIAPAY_CHECKBOX'),
            'KKIAPAY_POSITION' => Configuration::get('KKIAPAY_POSITION'),
        ];

        return $helper->generateForm($fieldsForm);
    }
}
