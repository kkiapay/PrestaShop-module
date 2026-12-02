# KKIAPAY / PrestaShop-module

KkiaPay allows businesses to safely receive payments by mobile money, credit card and bank account.

Kkiapay is developer friendly solution that allows you to accept mobile money and credit card, and direct bank payments in your application or website. Before using this plugin, make sure you have a right Merchant Account on Kkiapay, otherwise go and create your account. It is free and without pain.

KKIAPAY is available in:

* Benin
* Senegal [WIP]
* [More details at ](https://kkiapay.me/features/supported-countries)

### Prerequisites

* PrestaShop 8.2.x (security-maintained branch) or 9.x
* PHP version supported by your PrestaShop release, with the cURL extension
* Store currency: XOF


## Usage

* Install the module and set your **public key, private key and secret** (kkiapay dashboard > Developers).
  All three are required: every payment is verified server-side with the kkiapay status API
  before the order is created, and the payment option stays hidden until they are set.
* [More details at ](https://docs.kkiapay.me/v1/plugin-et-sdk/prestashop)

## Changelog

### 2.0.0
* Correctifs de sécurité et vérification renforcée des paiements côté serveur.
* La clé privée et le secret sont désormais obligatoires.
* Compatibilité PrestaShop 8.2 et 9.x.
