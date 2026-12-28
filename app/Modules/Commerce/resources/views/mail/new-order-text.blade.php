{{-- E-mail en texte brut : pas d'échappement HTML, sinon les apostrophes s'affichent « &#039; ». --}}
Nouvelle commande sur nasande.cg

Numéro : {!! $order->order_number !!}
Date : {!! ($order->placed_at ?? $order->created_at)?->timezone('Africa/Brazzaville')->format('d/m/Y à H:i') !!}
Total : {!! $order->formattedTotal() !!}

Articles :
@foreach ($order->items as $item)
- {!! $item->title !!} × {!! $item->quantity !!} = {!! number_format($item->line_total_minor, 0, ',', ' ') !!} {!! $order->currency_code !!}
@endforeach

Livraison ({!! $order->delivery_city !!}) : {!! $order->shipping_minor > 0 ? number_format($order->shipping_minor, 0, ',', ' ').' '.$order->currency_code : 'offerte' !!}
Paiement : {!! $order->paymentMethodLabel() !!}

@if ($order->isWhatsApp())
Commande préparée pour WhatsApp : le client doit encore vous envoyer le message. Son nom et son adresse arriveront dans la conversation.
@else
Client : {!! $order->customer_name !!}
Téléphone : {!! $order->customer_phone !!}
E-mail : {!! $order->customer_email !!}
Adresse : {!! $order->delivery_address_text !!}
@if ($order->customer_notes)
Note : {!! $order->customer_notes !!}
@endif
@endif

Voir la commande : {!! rtrim((string) config('app.url'), '/').route('admin.orders.show', $order, false) !!}
