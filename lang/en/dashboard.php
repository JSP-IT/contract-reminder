<?php

return [
    'title' => 'Dashboard',
    'subtitle' => 'Situation on :date',
    'summary' => 'Summary',
    'stats' => [
        'active' => 'Active contracts',
        'overdue' => 'Overdue deadlines',
        'soon' => 'Due within :days days',
        'upcoming' => 'Due in :from–:to days',
    ],
    'attention' => 'Needs attention within :days days',
    'attention_empty' => 'Nothing due in the next few weeks. Well done!',
    'all_deadlines' => 'All deadlines',
    'renewals' => 'Renewals in the next :days days',
    'renewals_hint' => 'These contracts renew automatically unless notice is given in time.',
    'renewals_empty' => 'No automatic renewals coming up.',
    'notice_by' => 'Notice by :date',
    'notice_passed' => 'Notice deadline passed on :date',
    'drafts' => ':count contract draft is waiting to be checked and activated.|:count contract drafts are waiting to be checked and activated.',
    'drafts_link' => 'Show the drafts',
    'scheduler_stale_title' => 'Reminders have not run recently',
    'scheduler_last_run' => 'Last run: :time.',
    'scheduler_never' => 'The reminder task has never run.',
    'scheduler_help' => 'Email reminders need the scheduler: run "php artisan schedule:work" or a cron job for "php artisan schedule:run". See the README.',
];
