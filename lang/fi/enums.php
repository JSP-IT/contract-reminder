<?php

return [
    'renewal_type' => [
        'fixed' => 'Määräaikainen',
        'automatic' => 'Uusiutuu automaattisesti',
        'manual' => 'Uusitaan päätöksellä',
        'indefinite' => 'Toistaiseksi voimassa',
    ],
    'status' => [
        'draft' => 'Luonnos',
        'active' => 'Voimassa',
        'notice_given' => 'Irtisanottu',
        'ended' => 'Päättynyt',
    ],
    'notice_unit' => [
        'days' => ':count päivä|:count päivää',
        'weeks' => ':count viikko|:count viikkoa',
        'months' => ':count kuukausi|:count kuukautta',
    ],
    'notice_unit_name' => [
        'days' => 'päivää',
        'weeks' => 'viikkoa',
        'months' => 'kuukautta',
    ],
    'deadline_type' => [
        'notice' => 'Irtisanomisen määräaika',
        'decision' => 'Uusimispäätös',
        'renewal' => 'Uusiutuu',
        'expiry' => 'Päättyy',
        'review' => 'Tarkistus',
    ],
    'urgency' => [
        'overdue' => 'Myöhässä',
        'today' => 'Tänään',
        'soon' => 'Pian',
        'upcoming' => 'Tulossa',
        'later' => 'Myöhemmin',
    ],
    'role' => [
        'viewer' => 'Lukija',
        'editor' => 'Muokkaaja',
        'admin' => 'Ylläpitäjä',
    ],
    'value_period' => [
        'one_time' => 'kertaluontoinen',
        'monthly' => 'kuukaudessa',
        'quarterly' => 'neljännesvuodessa',
        'annual' => 'vuodessa',
    ],
    'value_direction' => [
        'cost' => 'Kulu: me maksamme',
        'income' => 'Tulo: meille maksetaan',
    ],
];
