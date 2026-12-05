<?php

return [
    'reminder' => [
        'subject' => ':type :when: :title',
        'intro' => [
            'notice' => 'Sopimuksen ":title" irtisanomisen määräaika on :date. Jos sopimuksen ei haluta uusiutuvan, irtisano se viimeistään silloin.',
            'decision' => 'Päätä sopimuksen ":title" uusimisesta viimeistään :date, irtisanomisaika huomioiden.',
            'renewal' => 'Sopimus ":title" uusiutuu :date.',
            'expiry' => 'Sopimus ":title" päättyy :date.',
            'review' => 'Sopimuksen ":title" tarkistus on ajankohtainen :date.',
        ],
        'open' => 'Avaa sopimus',
        'disclaimer' => 'Muistutus perustuu Sopimusmuistuttajaan kirjattuihin ehtoihin. Tarkista tarkat ehdot itse sopimuksesta.',
        'footer' => 'Lähettäjä: Sopimusmuistuttaja',
    ],
    'test' => [
        'subject' => 'Sopimusmuistuttajan testiviesti',
        'title' => 'Sähköposti toimii',
        'body' => 'Tämä testiviesti vahvistaa, että Sopimusmuistuttaja voi lähettää sähköpostia. Muistutukset saapuvat tästä osoitteesta.',
    ],
];
