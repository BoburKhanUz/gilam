<?php

// Push texts (Phase 13, D7 / D19), nested by type (order.new → order → new).
// Staff texts name the order only — never the customer. :factory, :order, :amount, :date are filled by the renderer.
return [
    'currency' => 'soʻm',

    'order' => [
        'new' => ['title' => 'Yangi buyurtma', 'body' => 'Mijoz ilovasidan yangi buyurtma: :order.'],
        'price_confirmed' => ['title' => 'Narx tasdiqlandi', 'body' => 'Mijoz :order buyurtmasining yakuniy narxini tasdiqladi.'],
        'price_declined' => ['title' => 'Narx rad etildi', 'body' => 'Mijoz :order buyurtmasining yakuniy narxini rad etdi.'],
        'cancelled_by_customer' => ['title' => 'Buyurtma bekor qilindi', 'body' => 'Mijoz :order buyurtmasini bekor qildi.'],
        'accepted' => ['title' => ':factory', 'body' => ':order buyurtmangiz qabul qilindi.'],
        'rejected' => ['title' => ':factory', 'body' => ':order buyurtmangiz rad etildi.'],
        'pickup' => ['title' => ':factory', 'body' => ':order: gilamlarni olib ketish rejalashtirildi.'],
        'received' => ['title' => ':factory', 'body' => ':order: gilamlar qabul qilindi.'],
        'final_priced' => ['title' => ':factory', 'body' => ':order: oʻlchov yakunlandi, yakuniy narx :amount. Iltimos, tasdiqlang.'],
        'washing' => ['title' => ':factory', 'body' => ':order: yuvish boshlandi.'],
        'drying' => ['title' => ':factory', 'body' => ':order: quritish boshlandi.'],
        'ready' => ['title' => ':factory', 'body' => ':order buyurtmangiz tayyor.'],
        'delivering' => ['title' => ':factory', 'body' => ':order: yetkazib berish boshlandi.'],
        'completed' => ['title' => ':factory', 'body' => ':order buyurtmangiz yakunlandi. Rahmat!'],
        'cancelled' => ['title' => ':factory', 'body' => ':order buyurtmangiz bekor qilindi.'],
    ],

    'payment' => [
        'received' => ['title' => ':factory', 'body' => ':order: :amount toʻlov qabul qilindi.'],
    ],

    'district' => [
        'opened' => ['title' => 'Endi sizning hududingizda ham', 'body' => ':district: xizmat ochildi. Buyurtma berishingiz mumkin.'],
    ],

    'subscription' => [
        'expiring' => ['title' => 'Obuna tugamoqda', 'body' => 'Obunangiz :date kuni tugaydi. Uzaytirish uchun platformaga murojaat qiling.'],
        'expired' => ['title' => 'Obuna muddati tugadi', 'body' => 'Obuna muddati tugadi: maʼlumotlarni koʻrish mumkin, oʻzgartirib boʻlmaydi.'],
        'payment_recorded' => ['title' => 'Obuna toʻlovi qayd etildi', 'body' => ':amount qabul qilindi. Obuna :date gacha amal qiladi.'],
    ],
];
