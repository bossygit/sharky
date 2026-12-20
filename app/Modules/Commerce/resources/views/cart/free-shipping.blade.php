{{-- Jauge vers la livraison offerte : le camion avance avec le montant des produits (page panier et panneau). --}}
@if ($freeShippingThreshold > 0)
    @php($progress = min(100, (int) floor($subtotal * 100 / $freeShippingThreshold)))
    <div class="ship-progress{{ $missingForFreeShipping === 0 ? ' is-free' : '' }}" style="--p: {{ $progress }}%" data-progress="{{ $progress }}">
        <p class="ship-progress-text" aria-live="polite">
            @if ($missingForFreeShipping > 0)
                Plus que <strong>{{ number_format($missingForFreeShipping, 0, ',', ' ') }} XAF</strong> pour profiter de la livraison offerte
            @else
                <svg class="ship-check" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                Bravo, la livraison vous est <strong>offerte</strong>
            @endif
        </p>
        <div class="ship-track" role="progressbar" aria-label="Progression vers la livraison offerte"
             aria-valuemin="0" aria-valuemax="{{ $freeShippingThreshold }}" aria-valuenow="{{ min($subtotal, $freeShippingThreshold) }}"
             aria-valuetext="{{ number_format(min($subtotal, $freeShippingThreshold), 0, ',', ' ') }} XAF sur {{ number_format($freeShippingThreshold, 0, ',', ' ') }} XAF">
            <div class="ship-fill">
                <span class="ship-truck" aria-hidden="true">
                    <svg viewBox="0 0 32 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 5h17v12H2z" fill="currentColor" fill-opacity=".12"/><path d="M19 9h6l4 4.5V17h-10z" fill="currentColor" fill-opacity=".12"/><circle cx="8" cy="18.5" r="2.5" fill="#fff"/><circle cx="24" cy="18.5" r="2.5" fill="#fff"/></svg>
                </span>
            </div>
        </div>
        <div class="ship-scale" aria-hidden="true"><span>0</span><span>{{ number_format($freeShippingThreshold, 0, ',', ' ') }} XAF</span></div>
    </div>
@endif
