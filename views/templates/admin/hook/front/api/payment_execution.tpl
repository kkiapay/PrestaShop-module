{extends "$layout"}
{block name="content"}
    <section id="content-hook_payment_return" class="card definition-list">
      <div class="card-block">
        <div class="row">
          <div class="col-md-12">
            	<p><h3>{l s='Reçu de paiement' mod='kkiapay'}</h3>
        <br />- {l s='Numéro de commande' mod='kkiapay'} : <span class="price"><strong>{$num_cart|escape:'htmlall':'UTF-8'}</strong></span>
		<br /><br />- {l s='Montant à payer' mod='kkiapay'} : <span class="price"><strong>CFA{$price|escape:'htmlall':'UTF-8'}</strong></span>
		<br /><br />- {l s='Moyen de paiement' mod='kkiapay'} : <span class="price"><strong>{$moyen_payment|escape:'htmlall':'UTF-8'}</strong></span>
        <br /><br />- {l s='Date' mod='kkiapay'} : <span class="price"><strong>{$date|escape:'htmlall':'UTF-8'}</strong></span>
    	</p>

        <div id="payment-confirmation">
            <div class="ps-shown-by-js">
                <button class="btn btn-primary center-block kkiapay-button-prestashop">
                    {l s='Confirmer' mod='kkiapay'}
                </button>
                </div>
                <div class="ps-hidden-by-js">
          </div>
        </div>

          </div>
        </div>
      </div>
    </section>


  <script src="https://cdn.kkiapay.me/k.js"></script>
  <script type="text/javascript">
    var kkiapayWidgetConfig = {$kkiapay_widget_json nofilter};
    var kkiapayReturnUrl = {$kkiapay_return_url_json nofilter};
    {literal}
    (function () {
      var button = document.querySelector('.kkiapay-button-prestashop');
      var redirecting = false;

      // The browser only forwards the transaction id: the order is created by the
      // server after it has verified the transaction with the kkiapay API.
      function goToReturnUrl(transactionId) {
        if (redirecting || !transactionId) {
          return;
        }
        redirecting = true;
        var url = new URL(kkiapayReturnUrl, window.location.href);
        url.searchParams.set('transaction_id', transactionId);
        window.location.assign(url.toString());
      }

      window.addSuccessListener(function (response) {
        goToReturnUrl(response && response.transactionId);
      });

      button.addEventListener('click', function (event) {
        event.preventDefault();
        window.openKkiapayWidget(kkiapayWidgetConfig);
      });
    })();
    {/literal}
  </script>

{/block}
