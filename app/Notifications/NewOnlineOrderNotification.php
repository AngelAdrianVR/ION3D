<?php

namespace App\Notifications;

use App\Models\OnlineOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewOnlineOrderNotification extends Notification
{
    use Queueable;

    public function __construct(public OnlineOrder $order)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $items = $this->order->items->sum('quantity');

        return [
            'title' => 'Nuevo pedido pagado #'.$this->order->folio,
            'type' => 'online_order',
            'url' => route('online-orders.index', ['order' => $this->order->id]),
            'message' => $this->order->customer_name
                .' realizó un pedido #'.$this->order->folio
                .' por $'.number_format((float) $this->order->total, 2)
                .' MXN ('.$items.' artículo(s)).',
            'icon' => 'fa-solid fa-bag-shopping',
            'color' => 'text-emerald-500',
            'reference' => $this->order->reference,
        ];
    }
}
