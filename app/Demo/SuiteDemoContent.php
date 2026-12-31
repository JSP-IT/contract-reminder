<?php

namespace App\Demo;

use App\Enums\ContractStatus;
use App\Enums\DeadlineType;
use App\Enums\NoticeUnit;
use App\Enums\RenewalType;
use App\Enums\UserRole;
use App\Enums\ValueDirection;
use App\Enums\ValuePeriod;
use App\Models\Category;
use App\Models\Contract;
use App\Models\DeadlineTask;
use App\Models\Partner;
use App\Models\ReminderDelivery;
use App\Models\TrackedDocument;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The content of the suite demo (see SuiteDemo): what "Esimerkki Oy" / "Example Ltd", a small Finnish company, keeps
 * in Contract Reminder. Partly the same contracts as the sample data of DemoDataSeeder. All dates are relative to
 * today in the requested time zone:
 *
 *  - overdue: a missed notice deadline, a passed review date and a contract that has ended but is not marked ended;
 *  - today: a notice deadline and a review date of the caller's contracts, and a contract that ends;
 *  - within 7 and 30 days: notice deadlines, renewal decisions and contract ends;
 *  - later: the rest, among them a customer's maintenance agreement that brings income every quarter (the other values
 *    are costs, most with VAT 25.5 %), and history: an ended and an archived contract and reminders sent earlier;
 *  - two contracts added earlier today, one of them by the caller;
 *  - a draft that the caller made from an accepted quotation in Quotation Calculator today, waiting to be activated,
 *    with the liability insurance certificate it requires added to Document Expiry Tracker;
 *  - the notice deadline of the office lease, sent as a task to Business Checklists yesterday.
 */
final class SuiteDemoContent
{
    /** What SuiteDemoLinks finds the records by that are linked with other apps. */
    public const MAINTENANCE_REFERENCE = 'HS-2025-12';

    public const INSURANCE_ID = 'document-demo-1';

    public const TASK_ID = 'checklist-demo-1';

    private readonly CarbonImmutable $today;

    private readonly bool $fi;

    public function __construct(private readonly User $caller, private readonly string $zone, string $locale)
    {
        $this->today = CarbonImmutable::now($zone)->startOfDay();
        $this->fi = $locale === 'fi';
    }

    public function create(): void
    {
        $today = $this->today;
        $me = $this->caller;
        $maija = $this->person('Maija Virtanen', 'maija.virtanen', UserRole::Editor);
        $juha = $this->person('Juha Nieminen', 'juha.nieminen', UserRole::Editor);
        $this->person('Anna Mäkinen', 'anna.makinen', UserRole::Viewer);

        $facilities = $this->category($this->t('Toimitilat', 'Facilities'), 'teal', $this->t('Vuokrat, siivous ja kiinteistöpalvelut', 'Leases, cleaning and property services'));
        $it = $this->category($this->t('IT ja ohjelmistot', 'IT and software'), 'blue', $this->t('Lisenssit, palvelimet ja tietoliikenne', 'Licences, hosting and telecoms'));
        $services = $this->category($this->t('Palvelut', 'Services'), 'violet');
        $insurance = $this->category($this->t('Vakuutukset', 'Insurance'), 'amber');
        $vehicles = $this->category($this->t('Ajoneuvot', 'Vehicles'), 'slate');
        $staff = $this->category($this->t('Henkilöstö', 'Staff'), 'green', $this->t('Työterveys ja palkanlaskenta', 'Occupational health and payroll'));

        $landlord = $this->partner($this->t('Esimerkkikiinteistöt Oy', 'Example Properties Ltd'), $this->t('Kaisa Kiinteistö', 'Kate Property'), 'leasing@example.com', $this->t('Esimerkkikatu 1, 00100 Helsinki', '1 Example Street, Example City'));
        $cleaning = $this->partner($this->t('Puhdas Toimisto Oy', 'Clean Office Ltd'), $this->t('Pekka Puhdas', 'Paul Clean'), 'sales@example.net');
        $software = $this->partner($this->t('Pilvikirjanpito Oy', 'Cloud Books Ltd'), null, 'support@example.org');
        $hosting = $this->partner($this->t('Verkkotähti Oy', 'Web Star Ltd'), $this->t('Ville Verkko', 'Will Web'), 'billing@example.com');
        $insurer = $this->partner($this->t('Esimerkkivakuutus', 'Example Insurance'), $this->t('Ilona Vakuutus', 'Ivy Cover'), 'business@example.net');
        $consulting = $this->partner($this->t('Neuvonantajat Oy', 'Advisers Ltd'), $this->t('Niko Neuvoja', 'Nick Adviser'), 'office@example.org');
        $printing = $this->partner($this->t('Tulostinvuokraus Oy', 'Printer Leasing Ltd'), null, 'contracts@example.com');
        $security = $this->partner($this->t('Turvavahti Oy', 'Safe Watch Ltd'), null, 'info@example.net');
        $telecom = $this->partner($this->t('Puhelinyhtiö Esimerkki', 'Example Telecom'), null, 'business@example.org');
        $health = $this->partner($this->t('Työterveys Esimerkki Oy', 'Example Occupational Health Ltd'), $this->t('Terhi Terveys', 'Tess Health'), 'yritykset@example.com');
        $payroll = $this->partner($this->t('Palkka-apu Oy', 'Payroll Help Ltd'), null, 'asiakaspalvelu@example.net');
        $cars = $this->partner($this->t('Autoleasing Esimerkki Oy', 'Example Car Leasing Ltd'), null, 'leasing@example.org');
        $waste = $this->partner($this->t('Kierrätyspalvelu Esimerkki', 'Example Recycling'), null, 'info@example.com');
        $storage = $this->partner($this->t('Varastohotelli Oy', 'Storage Hotel Ltd'), null, 'varaukset@example.net');
        $coffee = $this->partner($this->t('Kahvihetki Oy', 'Coffee Break Ltd'), null, 'myynti@example.org');
        $backup = $this->partner($this->t('Varmuuskopio Oy', 'Safe Backup Ltd'), null, 'support@example.com');
        // A customer. By the invented business ID, the same as in the other apps, Customer Management finds its contracts.
        $housing = $this->partner($this->t('Asunto Oy Koivurinne', 'Koivurinne Housing Company'), 'Anna Laine', 'anna.laine@example.com', $this->t('Koivurinteentie 4, 02100 Espoo', 'Koivurinteentie 4, 02100 Espoo, Finland'), '0000001-9');

        // Overdue: the notice deadline was five days ago, before the renewal, and nobody has acted on it yet.
        $printer = $this->contract($me, [
            'title' => $this->t('Tulostimien leasing', 'Printer leasing'), 'reference' => 'TL-5521',
            'partner_id' => $printing->id, 'category_id' => $it->id, 'renewal_type' => RenewalType::Automatic,
            'start_date' => $today->subYears(3)->addMonths(2), 'end_date' => $today->addMonthsNoOverflow(2)->subDays(5),
            'renewal_period_months' => 12, 'notice_period' => 2, 'notice_unit' => NoticeUnit::Months,
            'value_amount' => '185.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
            'notes' => $this->t('Laitteet vanhenevat, kilpailutus kesken.', 'The devices are ageing; a new tender is in progress.'),
        ], created: $today->subYears(3)->addMonths(2));

        // Overdue: the price review was four days ago.
        $this->contract($juha, [
            'title' => $this->t('Puhelin- ja mobiililiittymät', 'Phone and mobile subscriptions'), 'partner_id' => $telecom->id,
            'category_id' => $it->id, 'renewal_type' => RenewalType::Indefinite, 'start_date' => $today->subYears(4),
            'notice_period' => 1, 'notice_unit' => NoticeUnit::Months, 'review_date' => $today->subDays(4),
            'value_amount' => '310.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly, 'value_vat_rate' => null,
            'notes' => $this->t('Tarkista hinnat ja vertaa tarjouksiin.', 'Check the prices and compare offers.'),
        ], created: $today->subYears(2));

        // Overdue: ended three days ago but not yet marked as ended.
        $this->contract($maija, [
            'title' => $this->t('Varastotilan vuokra', 'Storage unit rental'), 'partner_id' => $storage->id,
            'category_id' => $facilities->id, 'renewal_type' => RenewalType::Fixed,
            'start_date' => $today->subYear()->subDays(3), 'end_date' => $today->subDays(3),
            'value_amount' => '95.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
            'notes' => $this->t('Varasto tyhjennetty, avaimet palautettava.', 'The unit has been emptied; the keys must be returned.'),
        ], created: $today->subYear()->subDays(10));

        // Today: the caller's notice deadline (30 days before the end of the term).
        $this->contract($me, [
            'title' => $this->t('Kirjanpito-ohjelmiston tilaus', 'Accounting software subscription'), 'reference' => 'CB-88213',
            'partner_id' => $software->id, 'category_id' => $it->id, 'renewal_type' => RenewalType::Automatic,
            'start_date' => $today->subYears(2)->addDays(30), 'end_date' => $today->addDays(30), 'renewal_period_months' => 12,
            'notice_period' => 30, 'notice_unit' => NoticeUnit::Days,
            'value_amount' => '1180.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Annual,
            'notes' => $this->t('Päätä tänään: jatketaanko vai vaihdetaanko ohjelmistoa?', 'Decide today: renew, or switch to another product?'),
        ], created: $today->subYears(2)->addDays(30));

        // Today: the caller's review date.
        $this->contract($me, [
            'title' => $this->t('Työterveyshuolto', 'Occupational health care'), 'partner_id' => $health->id,
            'category_id' => $staff->id, 'renewal_type' => RenewalType::Automatic,
            'start_date' => $today->subYears(2)->subMonths(4), 'end_date' => $today->addMonthsNoOverflow(8), 'renewal_period_months' => 12,
            'notice_period' => 3, 'notice_unit' => NoticeUnit::Months, 'review_date' => $today,
            'value_amount' => '4200.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Annual, 'value_vat_rate' => '0.00',
            'notes' => $this->t('Vuosikatsaus palveluntarjoajan kanssa: käyttöaste ja hinnat.', 'Annual review with the provider: usage and prices.'),
        ], [[$this->t('Toimintasuunnitelma', 'Occupational health plan'), 'https://docs.example.com/contracts/occupational-health.pdf']], created: $today->subYears(2)->subMonths(4));

        // Today: ends.
        $this->contract($juha, [
            'title' => $this->t('Jätehuollon määräaikainen sopimus', 'Fixed-term waste management'), 'partner_id' => $waste->id,
            'category_id' => $facilities->id, 'renewal_type' => RenewalType::Fixed,
            'start_date' => $today->subYears(2), 'end_date' => $today,
            'value_amount' => '68.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
        ], created: $today->subYears(2));

        // Within 7 days: ends.
        $this->contract($juha, [
            'title' => $this->t('Pakettiauton leasing', 'Van leasing'), 'reference' => 'AL-20417',
            'partner_id' => $cars->id, 'category_id' => $vehicles->id, 'renewal_type' => RenewalType::Fixed,
            'start_date' => $today->subYears(3)->addDays(6), 'end_date' => $today->addDays(6),
            'value_amount' => '540.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
            'notes' => $this->t('Auton palautus leasingyhtiölle, uusi auto tilattu.', 'The van goes back to the leasing company; a new one is on order.'),
        ], created: $today->subYears(3)->addDays(6));

        // Within 30 days: notice deadlines, a renewal decision and an end.
        $lease = $this->contract($me, [
            'title' => $this->t('Toimitilan vuokrasopimus', 'Office lease'), 'reference' => 'VS-2021-004',
            'partner_id' => $landlord->id, 'category_id' => $facilities->id, 'renewal_type' => RenewalType::Automatic,
            'start_date' => $today->subYears(3)->startOfMonth(), 'end_date' => $today->addMonthsNoOverflow(3)->addDays(10),
            'renewal_period_months' => 12, 'notice_period' => 3, 'notice_unit' => NoticeUnit::Months,
            'value_amount' => '2400.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
            'notes' => $this->t('Irtisanominen kirjallisesti vuokranantajalle. Vuokrantarkistus vuosittain indeksin mukaan.', 'Notice must be given to the landlord in writing. Rent is index-linked annually.'),
        ], [[$this->t('Allekirjoitettu sopimus', 'Signed contract'), 'https://docs.example.com/contracts/office-lease.pdf'], [$this->t('Pohjapiirros', 'Floor plan'), 'https://docs.example.com/contracts/office-floor-plan.pdf']], created: $today->subYears(3)->startOfMonth());

        $this->contract($maija, [
            'title' => $this->t('Siivouspalvelu', 'Cleaning services'), 'partner_id' => $cleaning->id, 'category_id' => $facilities->id,
            'renewal_type' => RenewalType::Automatic, 'start_date' => $today->subYear()->addDays(50),
            'end_date' => $today->addMonthsNoOverflow(1)->addDays(20), 'renewal_period_months' => 12,
            'notice_period' => 1, 'notice_unit' => NoticeUnit::Months,
            'value_amount' => '640.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
        ], created: $today->subYear()->addDays(50));

        $this->contract($me, [
            'title' => $this->t('Yritysvakuutus', 'Business insurance'), 'reference' => 'POL-778812',
            'partner_id' => $insurer->id, 'category_id' => $insurance->id, 'renewal_type' => RenewalType::Manual,
            'start_date' => $today->subYear()->addDays(40), 'end_date' => $today->addDays(40),
            'notice_period' => 1, 'notice_unit' => NoticeUnit::Months,
            'value_amount' => '3150.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Annual, 'value_vat_rate' => '0.00',
        ], [[$this->t('Vakuutuskirja', 'Insurance policy'), 'https://docs.example.com/contracts/business-insurance.pdf']], created: $today->subYear()->addDays(40));

        $this->contract($juha, [
            'title' => $this->t('Palkanlaskentapalvelu', 'Payroll service'), 'partner_id' => $payroll->id,
            'category_id' => $staff->id, 'renewal_type' => RenewalType::Manual,
            'start_date' => $today->subYears(2)->addDays(74), 'end_date' => $today->addDays(74),
            'notice_period' => 60, 'notice_unit' => NoticeUnit::Days,
            'value_amount' => '220.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
        ], created: $today->subYears(2)->addDays(74));

        $this->contract($maija, [
            'title' => $this->t('Konsultoinnin puitesopimus', 'Consulting framework agreement'), 'partner_id' => $consulting->id,
            'category_id' => $services->id, 'renewal_type' => RenewalType::Fixed,
            'start_date' => $today->subYears(2)->addDays(25), 'end_date' => $today->addDays(25),
            'value_amount' => '48000.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::OneTime,
        ], created: $today->subYears(2)->addDays(25));

        // Later.
        $this->contract($juha, [
            'title' => $this->t('Verkkosivujen palvelintila', 'Website hosting'), 'partner_id' => $hosting->id, 'category_id' => $it->id,
            'renewal_type' => RenewalType::Automatic, 'start_date' => $today->subMonths(5),
            'end_date' => $today->addDays(200), 'renewal_period_months' => 12,
            'notice_period' => 2, 'notice_unit' => NoticeUnit::Weeks,
            'value_amount' => '29.90', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
        ], created: $today->subMonths(5));

        $this->contract($me, [
            'title' => $this->t('Johdon neuvonantajasopimus', 'Management advisory agreement'), 'partner_id' => $consulting->id,
            'category_id' => $services->id, 'renewal_type' => RenewalType::Fixed,
            'start_date' => $today->subMonths(4), 'end_date' => $today->addMonthsNoOverflow(8),
            'review_date' => $today->addDays(55), 'is_confidential' => true,
            'value_amount' => '2500.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
            'notes' => $this->t('Luottamuksellinen: näkyy vain ylläpitäjille ja vastuuhenkilölle.', 'Confidential: visible only to administrators and the owner.'),
        ], created: $today->subMonths(4));

        $this->contract($me, [
            'title' => $this->t('Hälytysvalvonta', 'Alarm monitoring'), 'partner_id' => $security->id, 'category_id' => $facilities->id,
            'renewal_type' => RenewalType::Automatic, 'status' => ContractStatus::NoticeGiven,
            'start_date' => $today->subYears(2)->addMonths(3), 'end_date' => $today->addMonthsNoOverflow(3),
            'renewal_period_months' => 12, 'notice_period' => 1, 'notice_unit' => NoticeUnit::Months,
            'notice_given_on' => $today->subDays(20),
            'value_amount' => '89.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
        ], created: $today->subYears(2)->addMonths(3));

        // Income: a customer pays for maintenance every quarter.
        $this->contract($maija, [
            'title' => $this->t('Kiinteistön huoltosopimus', 'Property maintenance agreement'), 'reference' => self::MAINTENANCE_REFERENCE,
            'partner_id' => $housing->id, 'category_id' => $services->id, 'renewal_type' => RenewalType::Automatic,
            'start_date' => $today->subMonths(9)->startOfMonth(), 'end_date' => $today->subMonths(9)->startOfMonth()->addYears(2)->subDay(),
            'renewal_period_months' => 12, 'notice_period' => 3, 'notice_unit' => NoticeUnit::Months,
            'value_amount' => '1450.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Quarterly, 'value_direction' => ValueDirection::Income,
            'notes' => $this->t('Huolto neljännesvuosittain, laskutus jakson alussa.', 'Maintenance every quarter, invoiced at the start of each quarter.'),
        ], created: $today->subMonths(9)->startOfMonth());

        $this->contract($maija, [
            'title' => $this->t('Sähkösopimus', 'Electricity contract'), 'category_id' => $facilities->id,
            'renewal_type' => RenewalType::Fixed, 'start_date' => $today->subMonths(8), 'end_date' => $today->addDays(120),
            'notes' => $this->t('Kiinteä hinta 8,9 snt/kWh. Kilpailuta ennen päättymistä.', 'Fixed price 8.9 c/kWh. Request new offers before it ends.'),
            'reminder_days' => '60,30',
        ], created: $today->subMonths(8));

        // History: an ended and an archived contract.
        $this->contract($juha, [
            'title' => $this->t('Vanha IT-tukisopimus', 'Former IT support agreement'), 'partner_id' => $hosting->id, 'category_id' => $it->id,
            'renewal_type' => RenewalType::Fixed, 'status' => ContractStatus::Ended,
            'start_date' => $today->subYears(3), 'end_date' => $today->subMonths(2),
        ], created: $today->subYears(3));

        $archived = $this->contract($me, [
            'title' => $this->t('Vanha puhelinvaihde', 'Former phone exchange'), 'partner_id' => $telecom->id, 'category_id' => $it->id,
            'renewal_type' => RenewalType::Fixed, 'status' => ContractStatus::Ended,
            'start_date' => $today->subYears(6), 'end_date' => $today->subYear(),
        ], created: $today->subYears(6));
        $archived->forceFill(['archived_at' => $this->stored($today->subMonths(10)->setTime(14, 5)), 'updated_at' => $this->stored($today->subMonths(10)->setTime(14, 5))])->save();

        // Added earlier today: one by a colleague and one by the caller.
        $now = CarbonImmutable::now($this->zone);
        $this->contract($maija, [
            'title' => $this->t('Kahviautomaatin vuokra', 'Coffee machine rental'), 'partner_id' => $coffee->id,
            'category_id' => $facilities->id, 'renewal_type' => RenewalType::Automatic,
            'start_date' => $today, 'end_date' => $today->addYear()->subDay(), 'renewal_period_months' => 12,
            'notice_period' => 1, 'notice_unit' => NoticeUnit::Months,
            'value_amount' => '79.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
        ], created: $now->subMinutes(95)->max($today));

        $this->contract($me, [
            'title' => $this->t('Pilvivarmuuskopiointi', 'Cloud backup service'), 'partner_id' => $backup->id,
            'category_id' => $it->id, 'renewal_type' => RenewalType::Automatic,
            'start_date' => $today, 'end_date' => $today->addYear()->subDay(), 'renewal_period_months' => 12,
            'notice_period' => 30, 'notice_unit' => NoticeUnit::Days,
            'value_amount' => '39.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
        ], [[$this->t('Tilausvahvistus', 'Order confirmation'), 'https://docs.example.com/contracts/cloud-backup-order.pdf']], created: $now->subMinutes(20)->max($today));

        // A draft made from an accepted quotation in Quotation Calculator earlier today, waiting to be checked: the
        // customer of the quotation is the partner. The quotation is in the example data of Quotation Calculator with the
        // same net total; the suite brings its link (SuiteDemoLinks). Like every draft made from another app, it has no VAT
        // rate yet, and it is in the cash flow with the status `draft`.
        $renovation = $this->contract($me, [
            'title' => $this->t('Kerhohuoneen remontti', 'Club room renovation'), 'partner_id' => $housing->id,
            'status' => ContractStatus::Draft, 'renewal_type' => RenewalType::Fixed,
            'start_date' => $today->addDays(14), 'end_date' => $today->addDays(42),
            'value_amount' => '4510.80', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::OneTime, 'value_direction' => ValueDirection::Income,
            'value_vat_rate' => null,
        ], created: $now->subMinutes(10)->max($today), source: [
            'source_app' => 'quotation-calculator',
            'source_title' => $this->t('Kerhohuoneen remontti', 'Club room renovation'),
        ]);

        // The housing company asks for the caller's liability insurance certificate before the work starts, so it was
        // added to Document Expiry Tracker from the draft; it expires in two weeks. The document is in that app's
        // example data; the suite brings its link (SuiteDemoLinks). It is never asked about.
        $added = $this->stored($now->subMinutes(5)->max($today));
        $certificate = new TrackedDocument;
        $certificate->forceFill([
            'contract_id' => $renovation->id, 'app' => 'document-expiry-tracker', 'document_id' => self::INSURANCE_ID,
            'title' => $this->t('Vastuuvakuutustodistus', 'Liability insurance certificate'), 'url' => null,
            'status' => TrackedDocument::EXPIRING, 'expiry_on' => $today->addDays(14), 'renewed_on' => null,
            'added_by' => $me->id, 'added_at' => $added, 'demo' => true, 'created_at' => $added, 'updated_at' => $added,
        ])->save();

        // The notice deadline of the lease was sent as a task to Business Checklists yesterday and is not done yet. The
        // suite brings the link to that app's example checklist (SuiteDemoLinks). It is never asked about.
        $leaseNotice = $lease->schedule($today)->noticeDeadline;
        if ($leaseNotice !== null) {
            $sent = $this->stored($today->subDay()->setTime(13, 40));
            $task = new DeadlineTask;
            $task->forceFill([
                'contract_id' => $lease->id, 'deadline_type' => DeadlineType::Notice, 'deadline_on' => $leaseNotice,
                'app' => 'business-checklists', 'app_name' => 'Business Checklists', 'task_id' => self::TASK_ID,
                'task_title' => $this->t('Päätä irtisanomisesta: Toimitilan vuokrasopimus', 'Decide on giving notice: Office lease'),
                'task_url' => null, 'task_status' => DeadlineTask::OPEN, 'sent_by' => $me->id, 'sent_at' => $sent,
                'demo' => true, 'created_at' => $sent, 'updated_at' => $sent,
            ])->save();
        }

        // Reminders sent earlier: 30 days before the notice deadline of the lease, 7 days before that of the printers.
        foreach ([[$lease, 30], [$printer, 7]] as [$contract, $offset]) {
            $notice = $contract->schedule($today)->noticeDeadline;
            if ($notice !== null && $notice->subDays($offset)->lessThan($today)) {
                $delivery = new ReminderDelivery([
                    'contract_id' => $contract->id, 'user_id' => $me->id, 'recipient' => $me->email,
                    'deadline_type' => 'notice', 'deadline_on' => $notice->toDateString(), 'offset_days' => $offset,
                    'status' => ReminderDelivery::SENT, 'sent_at' => $this->stored(CarbonImmutable::parse($notice->subDays($offset)->toDateString(), $this->zone)->setTime(7, 0)),
                ]);
                $delivery->forceFill(['demo' => true])->save();
            }
        }
    }

    private function t(string $fi, string $en): string
    {
        return $this->fi ? $fi : $en;
    }

    /**
     * A demo user: a fictitious person with an `.invalid` email address (no real address can ever be verified), no
     * password and no single sign-on subject. Active, so that the contracts they own stay editable as they are, but
     * without email reminders.
     */
    private function person(string $name, string $local, UserRole $role): User
    {
        $email = $local.'@demo.invalid';
        for ($n = 2; User::query()->whereRaw('lower(email) = ?', [$email])->exists(); $n++) {
            $email = $local.$n.'@demo.invalid';
        }

        $user = new User;
        $user->forceFill([
            'name' => $name, 'email' => $email, 'password' => null, 'oidc_subject' => null, 'role' => $role,
            'locale' => $this->fi ? 'fi' : 'en', 'is_active' => true, 'email_reminders' => false, 'demo' => true,
        ])->save();

        return $user;
    }

    /** A category of the demo, or the real category of the same name: category names are unique. */
    private function category(string $name, string $color, ?string $description = null): Category
    {
        $category = Category::query()->where('name', $name)->first();
        if ($category !== null) {
            return $category;
        }
        $category = new Category(['name' => $name, 'color' => $color, 'description' => $description]);
        $category->forceFill(['demo' => true])->save();

        return $category;
    }

    private function partner(string $name, ?string $contact, string $email, ?string $address = null, ?string $businessId = null): Partner
    {
        $partner = new Partner(['name' => $name, 'business_id' => $businessId, 'contact_person' => $contact, 'email' => $email, 'address' => $address]);
        $partner->forceFill(['demo' => true])->save();

        return $partner;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{0: string, 1: string}>  $documents
     * @param  CarbonImmutable  $created  When the contract was added; never later than now.
     * @param  array<string, string>  $source  Where a draft came from: source_app and source_title.
     */
    private function contract(User $owner, array $attributes, array $documents = [], ?CarbonImmutable $created = null, array $source = []): Contract
    {
        $created ??= $this->today;
        // Contracts of earlier days were added during office hours.
        if ($created->lessThan($this->today) && $created->equalTo($created->startOfDay())) {
            $created = $created->setTime(10, 15);
        }
        $created = $created->min(CarbonImmutable::now());
        // A value is without VAT, with Finland's general VAT rate unless the contract says otherwise.
        $contract = new Contract($attributes + [
            'status' => ContractStatus::Active, 'owner_id' => $owner->id,
            'value_vat_rate' => isset($attributes['value_amount']) ? '25.50' : null,
        ]);
        $contract->forceFill([
            'created_by' => $owner->id,
            'demo' => true,
            'created_at' => $this->stored($created),
            'updated_at' => $this->stored($created),
            ...$source,
        ])->save();
        foreach ($documents as [$label, $location]) {
            $document = $contract->documents()->make(['label' => $label, 'location' => $location]);
            $document->forceFill(['demo' => true, 'created_at' => $this->stored($created), 'updated_at' => $this->stored($created)])->save();
        }

        return $contract;
    }

    /** A time as the database stores it: in the application's time zone. */
    private function stored(CarbonImmutable $time): string
    {
        return $time->setTimezone((string) config('app.timezone'))->toDateTimeString();
    }
}
