<?php

return [
    'renewal_type' => [
        'fixed' => 'Fixed term',
        'automatic' => 'Renews automatically',
        'manual' => 'Renewal by decision',
        'indefinite' => 'Indefinite',
    ],
    'status' => [
        'draft' => 'Draft',
        'active' => 'Active',
        'notice_given' => 'Notice given',
        'ended' => 'Ended',
    ],
    'notice_unit' => [
        'days' => ':count day|:count days',
        'weeks' => ':count week|:count weeks',
        'months' => ':count month|:count months',
    ],
    'notice_unit_name' => [
        'days' => 'days',
        'weeks' => 'weeks',
        'months' => 'months',
    ],
    'deadline_type' => [
        'notice' => 'Notice deadline',
        'decision' => 'Renewal decision',
        'renewal' => 'Renews',
        'expiry' => 'Expires',
        'review' => 'Review',
    ],
    'urgency' => [
        'overdue' => 'Overdue',
        'today' => 'Today',
        'soon' => 'Soon',
        'upcoming' => 'Upcoming',
        'later' => 'Later',
    ],
    'role' => [
        'viewer' => 'Viewer',
        'editor' => 'Editor',
        'admin' => 'Administrator',
    ],
    'value_period' => [
        'one_time' => 'one-time',
        'monthly' => 'per month',
        'quarterly' => 'per quarter',
        'annual' => 'per year',
    ],
    'value_direction' => [
        'cost' => 'Cost: we pay',
        'income' => 'Income: we are paid',
    ],
];
