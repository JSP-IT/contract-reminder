<?php

return [
    'title' => 'Yleiskatsaus',
    'subtitle' => 'Tilanne :date',
    'summary' => 'Yhteenveto',
    'stats' => [
        'active' => 'Voimassa olevat sopimukset',
        'overdue' => 'Myöhässä olevat määräajat',
        'soon' => 'Erääntyy :days päivän sisällä',
        'upcoming' => 'Erääntyy :from–:to päivän päästä',
    ],
    'attention' => 'Vaatii huomiota :days päivän sisällä',
    'attention_empty' => 'Lähiviikkoina ei eräänny mitään. Hyvää työtä!',
    'all_deadlines' => 'Kaikki määräajat',
    'renewals' => 'Uusiutuvat seuraavan :days päivän aikana',
    'renewals_hint' => 'Nämä sopimukset uusiutuvat automaattisesti, ellei niitä irtisanota ajoissa.',
    'renewals_empty' => 'Automaattisia uusiutumisia ei ole tulossa.',
    'notice_by' => 'Irtisanottava viimeistään :date',
    'notice_passed' => 'Irtisanomisen määräaika päättyi :date',
    'drafts' => ':count sopimusluonnos odottaa tarkistusta ja voimaan ottamista.|:count sopimusluonnosta odottaa tarkistusta ja voimaan ottamista.',
    'drafts_link' => 'Näytä luonnokset',
    'scheduler_stale_title' => 'Muistutuksia ei ole ajettu viime aikoina',
    'scheduler_last_run' => 'Viimeksi ajettu: :time.',
    'scheduler_never' => 'Muistutustehtävää ei ole koskaan ajettu.',
    'scheduler_help' => 'Sähköpostimuistutukset tarvitsevat ajastimen: aja "php artisan schedule:work" tai cron-tehtävä komennolle "php artisan schedule:run". Katso README.',
];
