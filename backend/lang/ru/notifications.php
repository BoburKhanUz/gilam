<?php

// Push texts (Phase 13, D7 / D19), nested by type (order.new → order → new).
// Staff texts name the order only — never the customer. :factory, :order, :amount, :date are filled by the renderer.
return [
    'currency' => 'сум',

    'order' => [
        'new' => ['title' => 'Новый заказ', 'body' => 'Новый заказ из приложения клиента: :order.'],
        'price_confirmed' => ['title' => 'Цена подтверждена', 'body' => 'Клиент подтвердил итоговую цену заказа :order.'],
        'price_declined' => ['title' => 'Цена отклонена', 'body' => 'Клиент отклонил итоговую цену заказа :order.'],
        'cancelled_by_customer' => ['title' => 'Заказ отменён', 'body' => 'Клиент отменил заказ :order.'],
        'accepted' => ['title' => ':factory', 'body' => 'Ваш заказ :order принят.'],
        'rejected' => ['title' => ':factory', 'body' => 'Ваш заказ :order отклонён.'],
        'pickup' => ['title' => ':factory', 'body' => ':order: вывоз ковров запланирован.'],
        'received' => ['title' => ':factory', 'body' => ':order: ковры получены.'],
        'final_priced' => ['title' => ':factory', 'body' => ':order: замер завершён, итоговая цена :amount. Пожалуйста, подтвердите.'],
        'washing' => ['title' => ':factory', 'body' => ':order: началась стирка.'],
        'drying' => ['title' => ':factory', 'body' => ':order: началась сушка.'],
        'ready' => ['title' => ':factory', 'body' => 'Ваш заказ :order готов.'],
        'delivering' => ['title' => ':factory', 'body' => ':order: доставка началась.'],
        'completed' => ['title' => ':factory', 'body' => 'Ваш заказ :order завершён. Спасибо!'],
        'cancelled' => ['title' => ':factory', 'body' => 'Ваш заказ :order отменён.'],
    ],

    'payment' => [
        'received' => ['title' => ':factory', 'body' => ':order: получена оплата :amount.'],
    ],

    'district' => [
        'opened' => ['title' => 'Теперь и в вашем районе', 'body' => ':district: сервис открыт. Можно оформить заказ.'],
    ],

    'subscription' => [
        'expiring' => ['title' => 'Подписка заканчивается', 'body' => 'Подписка заканчивается :date. Для продления свяжитесь с платформой.'],
        'expired' => ['title' => 'Подписка истекла', 'body' => 'Подписка истекла: данные доступны для просмотра, изменения невозможны.'],
        'payment_recorded' => ['title' => 'Платёж за подписку зарегистрирован', 'body' => 'Получено :amount. Подписка действует до :date.'],
    ],
];
