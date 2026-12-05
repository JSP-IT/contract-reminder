<?php

return [
    'reminder' => [
        'subject' => ':type :when: :title',
        'intro' => [
            'notice' => 'The notice deadline of the contract ":title" is :date. If the contract should not renew, give notice no later than that day.',
            'decision' => 'Decide on the renewal of the contract ":title" no later than :date, taking the notice period into account.',
            'renewal' => 'The contract ":title" renews on :date.',
            'expiry' => 'The contract ":title" ends on :date.',
            'review' => 'The contract ":title" is due for review on :date.',
        ],
        'open' => 'Open the contract',
        'disclaimer' => 'This reminder is based on the terms entered in Contract Reminder. Check the contract itself for the exact terms.',
        'footer' => 'Sent by Contract Reminder',
    ],
    'test' => [
        'subject' => 'Contract Reminder test email',
        'title' => 'Email works',
        'body' => 'This test message confirms that Contract Reminder can send email. Reminders will arrive from this address.',
    ],
];
