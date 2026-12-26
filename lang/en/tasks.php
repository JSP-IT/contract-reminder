<?php

return [
    'send' => 'Send as a task',
    'send_label' => 'Send “:deadline” as a task',
    'title' => 'Send as a task',
    'deadline' => ':type :date',
    'intro' => 'Choose where the deadline goes in another app of Business Suite. The task gets the contract’s title, the deadline date, the contract’s owner as the responsible person and a link back to this contract.',
    'finishes' => [
        'review' => 'When the task is done there, the review is done: the review date is removed from this contract, once.',
        'other' => 'The task’s status is shown here. The contract itself stays as it is: record notice, renew or mark it ended here as usual.',
    ],
    'confidential' => 'This contract is confidential: everyone who can see the task in the other app sees its title.',
    'sign_in' => 'Your sign-in for other apps has ended. Sign in again to send tasks.',
    'sign_in_link' => 'Sign in again',
    'unavailable' => ':app is not reachable right now.',
    'none' => 'No app takes tasks from you right now.',
    'already_sent' => 'Already sent here: sending again gives the same task.',
    'targets' => 'Where the task goes',
    'confirm' => 'Send',
    'choose' => 'Choose where the task goes.',
    'gone' => 'That deadline is no longer in the contract’s schedule. Choose another one.',
    'sent' => 'Sent as a task to :app: :title',
    'sent_done' => 'Sent as a task to :app: :title.',
    'sent_meta' => 'Sent :date by :name',
    'sent_meta_date' => 'Sent :date',
    'status' => [
        'open' => 'Not done yet',
        'done' => 'Done',
        'done_on' => 'Done :date',
        'cancelled' => 'Cancelled',
    ],
    'errors' => [
        'forbidden' => 'You are not allowed to add tasks in :app.',
        'not_found' => 'That place no longer exists in :app. Choose another one.',
        'failed' => ':app is not reachable right now. Try again later.',
    ],
    'earlier' => 'Earlier deadlines sent as tasks',
    'review_cleared' => 'The review of :date was done in :app, so the review date was removed from the contract.',

    // The task in the other app, in the language of the person who sends it.
    'task' => [
        'title' => [
            'notice' => 'Decide on giving notice: :title',
            'decision' => 'Decide on renewal: :title',
            'expiry' => 'Contract ends: :title',
            'review' => 'Review the contract: :title',
        ],
        'deadline' => ':type: :date. :help',
        'partner' => 'Partner: :name',
        'reference' => 'Reference: :reference',
    ],
];
