<?php

namespace App\Support;

/** The apps of JSP-IT Business Suite, by their ids, for naming where a contract draft came from. */
final class SuiteApps
{
    /** @var array<string, string> */
    private const NAMES = [
        'business-calendar' => 'Business Calendar',
        'business-checklists' => 'Business Checklists',
        'cashflow-planner' => 'Cashflow Planner',
        'contract-reminder' => 'Contract Reminder',
        'document-expiry-tracker' => 'Document Expiry Tracker',
        'employee-onboarding' => 'Employee Onboarding',
        'equipment-checkout' => 'Equipment Checkout',
        'handover-log' => 'Handover Log',
        'meeting-minutes' => 'Meeting Minutes',
        'office-booking' => 'Office Booking',
        'price-list-builder' => 'Price List Builder',
        'quotation-calculator' => 'Quotation Calculator',
        'staff-manager' => 'JSP-StaffManager',
        'timesheet' => 'JSP-Timesheet',
    ];

    /** The app's name, or its id for an app that is not in the list. */
    public static function name(string $app): string
    {
        return self::NAMES[$app] ?? $app;
    }
}
