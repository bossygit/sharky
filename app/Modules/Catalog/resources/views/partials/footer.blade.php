<footer class="site-footer" role="contentinfo">
    <div class="container">
        <div>
            <p class="brand">nasande<span>.cg</span></p>
            <p>Parapharmacie, cosmétique et soin à Brazzaville.</p>
        </div>
        @if (config('commerce.whatsapp.enabled'))
            @inject('whatsAppContact', \App\Modules\Commerce\Application\WhatsAppOrderMessage::class)
            <div>
                <h2>Commander</h2>
                <ol>
                    <li>Choisissez vos produits.</li>
                    <li>Envoyez la commande sur WhatsApp : le message est rédigé pour vous.</li>
                    <li>Nous convenons ensemble de la livraison et du paiement (à la livraison ou par Mobile Money).</li>
                </ol>
            </div>
            <div>
                <h2>Contact</h2>
                <p><a href="{{ $whatsAppContact->contactUrl() }}" target="_blank" rel="noopener nofollow"
                      data-ga-event="whatsapp_contact" data-ga-params="{{ json_encode(['emplacement' => 'pied_de_page']) }}">WhatsApp {{ $whatsAppContact->displayNumber() }}</a></p>
                <p>Livraison à Brazzaville.</p>
            </div>
        @else
            <div>
                <h2>Livraison et paiement</h2>
                <p>Livraison à Brazzaville.</p>
                <p>Paiement Airtel Money, MTN MoMo ou à la livraison.</p>
            </div>
        @endif
        <p class="legal">&copy; {{ date('Y') }} {{ config('app.name') }} — Brazzaville, République du Congo.</p>
    </div>
</footer>
