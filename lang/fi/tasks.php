<?php

return [
    'send' => 'Lähetä tehtäväksi',
    'send_label' => 'Lähetä ”:deadline” tehtäväksi',
    'title' => 'Lähetä tehtäväksi',
    'deadline' => ':type :date',
    'intro' => 'Valitse, minne määräaika menee toisessa Business Suiten sovelluksessa. Tehtävä saa sopimuksen nimen, määräpäivän, vastuuhenkilöksi sopimuksen vastuuhenkilön ja linkin tähän sopimukseen.',
    'finishes' => [
        'review' => 'Kun tehtävä on tehty siellä, tarkistus on tehty: tarkistuspäivä poistetaan tältä sopimukselta kerran.',
        'other' => 'Tehtävän tila näkyy täällä. Sopimus itse pysyy ennallaan: kirjaa irtisanominen, uusi sopimus tai merkitse se päättyneeksi täällä tavalliseen tapaan.',
    ],
    'confidential' => 'Sopimus on luottamuksellinen: jokainen, joka näkee tehtävän toisessa sovelluksessa, näkee sen nimen.',
    'sign_in' => 'Kirjautumisesi muihin sovelluksiin on päättynyt. Kirjaudu uudelleen, niin voit lähettää tehtäviä.',
    'sign_in_link' => 'Kirjaudu uudelleen',
    'unavailable' => 'Sovellus :app ei ole juuri nyt tavoitettavissa.',
    'none' => 'Mikään sovellus ei ota sinulta tehtäviä juuri nyt.',
    'already_sent' => 'Lähetetty jo tänne: uusi lähetys antaa saman tehtävän.',
    'targets' => 'Minne tehtävä menee',
    'confirm' => 'Lähetä',
    'choose' => 'Valitse, minne tehtävä menee.',
    'gone' => 'Tätä määräaikaa ei enää ole sopimuksen aikataulussa. Valitse toinen.',
    'sent' => 'Lähetetty tehtäväksi sovellukseen :app: :title',
    'sent_done' => 'Lähetetty tehtäväksi sovellukseen :app: :title.',
    'sent_meta' => 'Lähetetty :date, :name',
    'sent_meta_date' => 'Lähetetty :date',
    'status' => [
        'open' => 'Ei vielä tehty',
        'done' => 'Tehty',
        'done_on' => 'Tehty :date',
        'cancelled' => 'Peruttu',
    ],
    'errors' => [
        'forbidden' => 'Sinulla ei ole oikeutta lisätä tehtäviä sovellukseen :app.',
        'not_found' => 'Valittua kohdetta ei enää ole sovelluksessa :app. Valitse toinen.',
        'failed' => 'Sovellus :app ei ole juuri nyt tavoitettavissa. Yritä myöhemmin uudelleen.',
    ],
    'earlier' => 'Aiemmat tehtäviksi lähetetyt määräajat',
    'review_cleared' => 'Tarkistus :date tehtiin sovelluksessa :app, joten tarkistuspäivä poistettiin sopimukselta.',

    // Tehtävä toisessa sovelluksessa, lähettäjän kielellä.
    'task' => [
        'title' => [
            'notice' => 'Päätä irtisanomisesta: :title',
            'decision' => 'Päätä uusimisesta: :title',
            'expiry' => 'Sopimus päättyy: :title',
            'review' => 'Tarkista sopimus: :title',
        ],
        'deadline' => ':type: :date. :help',
        'partner' => 'Kumppani: :name',
        'reference' => 'Viite: :reference',
    ],
];
