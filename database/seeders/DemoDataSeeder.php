<?php

namespace Database\Seeders;

use App\Enums\ContractStatus;
use App\Enums\NoticeUnit;
use App\Enums\RenewalType;
use App\Enums\UserRole;
use App\Enums\ValueDirection;
use App\Enums\ValuePeriod;
use App\Models\Category;
use App\Models\Contract;
use App\Models\Partner;
use App\Models\ReminderDelivery;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Fictional sample data for trying the application: three users, categories, partners and a dozen contracts whose
 * dates are relative to today, so that the dashboard always shows overdue, current and upcoming deadlines.
 * Written in Finnish or English depending on APP_LOCALE. Does nothing if contracts already exist.
 */
class DemoDataSeeder extends Seeder
{
    public const PASSWORD = 'demo-password';

    public function run(): void
    {
        if (Contract::query()->exists()) {
            $this->command?->warn('Contracts already exist: the demo data was not added.');

            return;
        }

        $fi = config('app.locale') === 'fi';
        $t = fn (string $fiText, string $enText): string => $fi ? $fiText : $enText;
        $today = CarbonImmutable::today();

        DB::transaction(function () use ($fi, $t, $today) {
            Setting::current()->update(['organization_name' => $t('Esimerkki Oy', 'Example Ltd')]);

            $password = Hash::make(self::PASSWORD);
            $locale = $fi ? 'fi' : 'en';
            $admin = $this->user('admin@example.com', $t('Aino Ylläpitäjä', 'Alex Admin'), UserRole::Admin, $password, $locale);
            $editor = $this->user('editor@example.com', $t('Eero Muokkaaja', 'Emma Editor'), UserRole::Editor, $password, $locale);
            $this->user('viewer@example.com', $t('Liisa Lukija', 'Victor Viewer'), UserRole::Viewer, $password, $locale);

            $facilities = Category::query()->create(['name' => $t('Toimitilat', 'Facilities'), 'color' => 'teal', 'description' => $t('Vuokrat, siivous ja kiinteistöpalvelut', 'Leases, cleaning and property services')]);
            $it = Category::query()->create(['name' => $t('IT ja ohjelmistot', 'IT and software'), 'color' => 'blue', 'description' => $t('Lisenssit, palvelimet ja tietoliikenne', 'Licences, hosting and telecoms')]);
            $services = Category::query()->create(['name' => $t('Palvelut', 'Services'), 'color' => 'violet', 'description' => null]);
            $insurance = Category::query()->create(['name' => $t('Vakuutukset', 'Insurance'), 'color' => 'amber', 'description' => null]);
            Category::query()->create(['name' => $t('Ajoneuvot', 'Vehicles'), 'color' => 'slate', 'description' => null]);

            $landlord = $this->partner($t('Esimerkkikiinteistöt Oy', 'Example Properties Ltd'), $t('Kaisa Kiinteistö', 'Kate Property'), 'leasing@example.com', $t('Esimerkkikatu 1, 00100 Helsinki', '1 Example Street, Example City'));
            $cleaning = $this->partner($t('Puhdas Toimisto Oy', 'Clean Office Ltd'), $t('Pekka Puhdas', 'Paul Clean'), 'sales@example.net');
            $software = $this->partner($t('Pilvikirjanpito Oy', 'Cloud Books Ltd'), null, 'support@example.org');
            $hosting = $this->partner($t('Verkkotähti Oy', 'Web Star Ltd'), $t('Ville Verkko', 'Will Web'), 'billing@example.com');
            $insurer = $this->partner($t('Esimerkkivakuutus', 'Example Insurance'), $t('Ilona Vakuutus', 'Ivy Cover'), 'business@example.net');
            $consulting = $this->partner($t('Neuvonantajat Oy', 'Advisers Ltd'), $t('Niko Neuvoja', 'Nick Adviser'), 'office@example.org');
            $printing = $this->partner($t('Tulostinvuokraus Oy', 'Printer Leasing Ltd'), null, 'contracts@example.com');
            $security = $this->partner($t('Turvavahti Oy', 'Safe Watch Ltd'), null, 'info@example.net');
            $telecom = $this->partner($t('Puhelinyhtiö Esimerkki', 'Example Telecom'), null, 'yritys@example.org');
            $customer = $this->partner($t('Asunto Oy Koivurinne', 'Koivurinne Housing Company'), 'Anna Laine', 'anna.laine@example.com', $t('Koivurinteentie 4, 02100 Espoo', 'Koivurinteentie 4, 02100 Espoo, Finland'));

            $lease = $this->contract([
                'title' => $t('Toimitilan vuokrasopimus', 'Office lease'), 'reference' => 'VS-2021-004',
                'partner_id' => $landlord->id, 'category_id' => $facilities->id, 'owner_id' => $admin->id,
                'renewal_type' => RenewalType::Automatic, 'start_date' => $today->subYears(3)->startOfMonth(),
                'end_date' => $today->addMonthsNoOverflow(3)->addDays(10), 'renewal_period_months' => 12,
                'notice_period' => 3, 'notice_unit' => NoticeUnit::Months,
                'value_amount' => '2400.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
                'notes' => $t('Irtisanominen kirjallisesti vuokranantajalle. Vuokrantarkistus vuosittain indeksin mukaan.', 'Notice must be given to the landlord in writing. Rent is index-linked annually.'),
            ], [[$t('Allekirjoitettu sopimus', 'Signed contract'), 'https://docs.example.com/contracts/office-lease.pdf']]);

            $this->contract([
                'title' => $t('Siivouspalvelu', 'Cleaning services'), 'partner_id' => $cleaning->id, 'category_id' => $facilities->id,
                'owner_id' => $editor->id, 'renewal_type' => RenewalType::Automatic, 'start_date' => $today->subYear()->addDays(50),
                'end_date' => $today->addMonthsNoOverflow(1)->addDays(20), 'renewal_period_months' => 12,
                'notice_period' => 1, 'notice_unit' => NoticeUnit::Months,
                'value_amount' => '640.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
            ]);

            $this->contract([
                'title' => $t('Kirjanpito-ohjelmiston tilaus', 'Accounting software subscription'), 'reference' => 'CB-88213',
                'partner_id' => $software->id, 'category_id' => $it->id, 'owner_id' => $editor->id,
                'renewal_type' => RenewalType::Automatic, 'start_date' => $today->subYears(2)->addDays(30),
                'end_date' => $today->addDays(30), 'renewal_period_months' => 12,
                'notice_period' => 30, 'notice_unit' => NoticeUnit::Days,
                'value_amount' => '1180.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Annual,
                'notify_emails' => 'finance@example.com',
            ]);

            $this->contract([
                'title' => $t('Verkkosivujen palvelintila', 'Website hosting'), 'partner_id' => $hosting->id, 'category_id' => $it->id,
                'owner_id' => $editor->id, 'renewal_type' => RenewalType::Automatic, 'start_date' => $today->subMonths(5),
                'end_date' => $today->addDays(200), 'renewal_period_months' => 12,
                'notice_period' => 2, 'notice_unit' => NoticeUnit::Weeks,
                'value_amount' => '29.90', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
            ]);

            $this->contract([
                'title' => $t('Tulostimien leasing', 'Printer leasing'), 'reference' => 'TL-5521',
                'partner_id' => $printing->id, 'category_id' => $it->id, 'owner_id' => $admin->id,
                'renewal_type' => RenewalType::Automatic, 'start_date' => $today->subYears(3)->addMonths(2),
                'end_date' => $today->addMonthsNoOverflow(2)->subDays(5), 'renewal_period_months' => 12,
                'notice_period' => 2, 'notice_unit' => NoticeUnit::Months,
                'value_amount' => '185.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
                'notes' => $t('Laitteet vanhenevat, kilpailutus kesken.', 'The devices are ageing; a new tender is in progress.'),
            ]);

            $this->contract([
                'title' => $t('Yritysvakuutus', 'Business insurance'), 'reference' => 'POL-778812',
                'partner_id' => $insurer->id, 'category_id' => $insurance->id, 'owner_id' => $admin->id,
                'renewal_type' => RenewalType::Manual, 'start_date' => $today->subYear()->addDays(40),
                'end_date' => $today->addDays(40), 'notice_period' => 1, 'notice_unit' => NoticeUnit::Months,
                'value_amount' => '3150.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Annual, 'value_vat_rate' => '0.00',
            ]);

            // Income: a customer pays for maintenance every quarter.
            $this->contract([
                'title' => $t('Kiinteistön huoltosopimus', 'Property maintenance agreement'), 'reference' => 'HS-2025-12',
                'partner_id' => $customer->id, 'category_id' => $services->id, 'owner_id' => $editor->id,
                'renewal_type' => RenewalType::Automatic, 'start_date' => $today->subMonths(9)->startOfMonth(),
                'end_date' => $today->subMonths(9)->startOfMonth()->addYears(2)->subDay(), 'renewal_period_months' => 12,
                'notice_period' => 3, 'notice_unit' => NoticeUnit::Months,
                'value_amount' => '1450.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Quarterly, 'value_direction' => ValueDirection::Income,
                'notes' => $t('Huolto neljännesvuosittain, laskutus jakson alussa.', 'Maintenance every quarter, invoiced at the start of each quarter.'),
            ]);

            $this->contract([
                'title' => $t('Konsultoinnin puitesopimus', 'Consulting framework agreement'), 'partner_id' => $consulting->id,
                'category_id' => $services->id, 'owner_id' => $editor->id, 'renewal_type' => RenewalType::Fixed,
                'start_date' => $today->subYears(2)->addDays(25), 'end_date' => $today->addDays(25),
                'value_amount' => '48000.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::OneTime,
            ]);

            $this->contract([
                'title' => $t('Johdon neuvonantajasopimus', 'Management advisory agreement'), 'partner_id' => $consulting->id,
                'category_id' => $services->id, 'owner_id' => $admin->id, 'renewal_type' => RenewalType::Fixed,
                'start_date' => $today->subMonths(4), 'end_date' => $today->addMonthsNoOverflow(8),
                'review_date' => $today->addDays(55), 'is_confidential' => true,
                'value_amount' => '2500.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
                'notes' => $t('Luottamuksellinen: näkyy vain ylläpitäjille ja vastuuhenkilölle.', 'Confidential: visible only to administrators and the owner.'),
            ]);

            $this->contract([
                'title' => $t('Puhelin- ja mobiililiittymät', 'Phone and mobile subscriptions'), 'partner_id' => $telecom->id,
                'category_id' => $it->id, 'owner_id' => $editor->id, 'renewal_type' => RenewalType::Indefinite,
                'start_date' => $today->subYears(4), 'notice_period' => 1, 'notice_unit' => NoticeUnit::Months,
                'review_date' => $today->addDays(12),
                'value_amount' => '310.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly, 'value_vat_rate' => null,
                'notes' => $t('Tarkista hinnat ja vertaa tarjouksiin.', 'Check the prices and compare offers.'),
            ]);

            $this->contract([
                'title' => $t('Hälytysvalvonta', 'Alarm monitoring'), 'partner_id' => $security->id, 'category_id' => $facilities->id,
                'owner_id' => $admin->id, 'renewal_type' => RenewalType::Automatic, 'status' => ContractStatus::NoticeGiven,
                'start_date' => $today->subYears(2)->addMonths(3), 'end_date' => $today->addMonthsNoOverflow(3),
                'renewal_period_months' => 12, 'notice_period' => 1, 'notice_unit' => NoticeUnit::Months,
                'notice_given_on' => $today->subDays(20),
                'value_amount' => '89.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
            ]);

            $this->contract([
                'title' => $t('Sähkösopimus', 'Electricity contract'), 'category_id' => $facilities->id, 'owner_id' => $editor->id,
                'renewal_type' => RenewalType::Fixed, 'start_date' => $today->subMonths(8), 'end_date' => $today->addDays(120),
                'notes' => $t('Kiinteä hinta 8,9 snt/kWh. Kilpailuta ennen päättymistä.', 'Fixed price 8.9 c/kWh. Request new offers before it ends.'),
                'reminder_days' => '60,30',
            ]);

            $this->contract([
                'title' => $t('Vanha IT-tukisopimus', 'Former IT support agreement'), 'partner_id' => $hosting->id, 'category_id' => $it->id,
                'owner_id' => $editor->id, 'renewal_type' => RenewalType::Fixed, 'status' => ContractStatus::Ended,
                'start_date' => $today->subYears(3), 'end_date' => $today->subMonths(2),
            ]);

            // Reminder history for the lease, as if the 30-day reminder of the notice deadline had already been sent.
            $notice = $lease->schedule($today)->noticeDeadline;
            if ($notice !== null) {
                ReminderDelivery::query()->create([
                    'contract_id' => $lease->id, 'user_id' => $admin->id, 'deadline_type' => 'notice',
                    'deadline_on' => $notice->toDateString(), 'offset_days' => 30, 'recipient' => $admin->email,
                    'status' => ReminderDelivery::SENT, 'sent_at' => $today->subDays(20)->setTime(7, 0),
                ]);
            }
        });

        $this->command?->info('Demo data added. Sign in as admin@example.com, editor@example.com or viewer@example.com with the password "'.self::PASSWORD.'".');
    }

    private function user(string $email, string $name, UserRole $role, string $password, string $locale): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'role' => $role, 'locale' => $locale, 'is_active' => true, 'email_reminders' => true]);
        $user->password = $password;
        $user->save();

        return $user;
    }

    private function partner(string $name, ?string $contact, string $email, ?string $address = null): Partner
    {
        return Partner::query()->create(['name' => $name, 'contact_person' => $contact, 'email' => $email, 'address' => $address]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{0: string, 1: string}>  $documents
     */
    private function contract(array $attributes, array $documents = []): Contract
    {
        // A value is without VAT, with Finland's general VAT rate unless the contract says otherwise.
        $contract = new Contract($attributes + [
            'status' => ContractStatus::Active,
            'value_vat_rate' => isset($attributes['value_amount']) ? '25.50' : null,
        ]);
        $contract->created_by = $attributes['owner_id'] ?? null;
        $contract->save();
        foreach ($documents as [$label, $location]) {
            $contract->documents()->create(['label' => $label, 'location' => $location]);
        }

        return $contract;
    }
}
