<?php

// CLAUDE.md §6 — başlangıç tahminleri, Faz 0 verisiyle güncellenecek
return [
    'pos_rate' => env('PRICING_POS_RATE', '0.0299'),              // sanal POS komisyonu (satış fiyatı üzerinden)
    'shipping_cost' => env('PRICING_SHIPPING_COST', '75.00'),     // tahmini kargo maliyeti (TL)
    'free_shipping_threshold' => env('PRICING_FREE_SHIPPING', '1500.00'),
    // Eşik altındaki siparişte müşteriden alınan kargo ücreti (sepet, Faz B). Gerçek kargo anlaşmasıyla güncellenecek.
    'customer_shipping_fee' => env('PRICING_CUSTOMER_SHIPPING', '89.90'),
    'default_margin_percent' => '20',
    'default_min_margin_amount' => '60.00',
    'default_rounding' => 'x.90',
];
