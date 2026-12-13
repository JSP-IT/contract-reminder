<?php

namespace App\Demo;

use App\Models\Category;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\DeadlineTask;
use App\Models\Partner;
use App\Models\ReminderDelivery;
use App\Models\Setting;
use App\Models\TrackedDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The demo data of the JSP-IT Business Suite (POST and DELETE /api/suite/demo): the contracts of a small Finnish company,
 * with dates relative to today, so that the dashboard, the suite summary and the "Today" feed all have something to
 * show. Every row it adds is marked with the `demo` column, so that it can be removed again without touching real
 * data; demo rows are never recognised by their content.
 *
 * The administrator who adds the data owns a natural share of the contracts. The other people are demo users with
 * fictitious names and `.invalid` email addresses, without a password or a single sign-on subject: they cannot sign
 * in, and single sign-on never links a person to them.
 */
final class SuiteDemo
{
    /** The tables that get demo rows, with their models. */
    private const MODELS = [Contract::class, ContractDocument::class, ReminderDelivery::class, DeadlineTask::class, TrackedDocument::class, Partner::class, Category::class, User::class, Setting::class];

    /** The organisation name the demo gives to empty settings, in both languages. */
    public const ORGANIZATION = ['fi' => 'Esimerkki Oy', 'en' => 'Example Ltd'];

    /** The number of demo rows stored. */
    public function count(): int
    {
        return array_sum(array_map(fn (string $model) => $model::query()->where('demo', true)->count(), self::MODELS));
    }

    /**
     * Adds a fresh set of demo data (an earlier set is removed first), in one transaction.
     *
     * @param  User  $caller  The administrator who adds the data; owns part of the contracts.
     * @param  string  $zone  The IANA time zone that defines today.
     * @param  string  $locale  The language of the content, fi or en.
     */
    public function add(User $caller, string $zone, string $locale): void
    {
        DB::transaction(function () use ($caller, $zone, $locale) {
            $this->removeAll();
            (new SuiteDemoContent($caller, $zone, $locale))->create();
            $this->fillOrganization($locale);
        });
    }

    /**
     * Removes every demo row and nothing else. A real record that refers to a demo record keeps existing and loses the
     * reference, as when the demo record is removed in the application: a real contract loses its demo owner, creator,
     * category or partner, and a real reminder delivery its demo user. What belongs to a demo contract (documents,
     * reminder deliveries, deadlines sent as tasks and tracked documents) goes with it, as when a contract is deleted.
     */
    public function remove(): void
    {
        DB::transaction(fn () => $this->removeAll());
    }

    private function removeAll(): void
    {
        $users = User::query()->select('id')->where('demo', true);
        $contracts = Contract::query()->select('id')->where('demo', true);
        $real = fn (string $model) => $model::query()->where('demo', false);

        $real(Contract::class)->whereIn('owner_id', $users)->update(['owner_id' => null]);
        $real(Contract::class)->whereIn('created_by', $users)->update(['created_by' => null]);
        $real(Contract::class)->whereIn('partner_id', Partner::query()->select('id')->where('demo', true))->update(['partner_id' => null]);
        $real(Contract::class)->whereIn('category_id', Category::query()->select('id')->where('demo', true))->update(['category_id' => null]);
        $real(ReminderDelivery::class)->whereIn('user_id', $users)->update(['user_id' => null]);
        $real(DeadlineTask::class)->whereIn('sent_by', $users)->update(['sent_by' => null]);
        $real(TrackedDocument::class)->whereIn('added_by', $users)->update(['added_by' => null]);

        $ofDemoContracts = fn (Builder $q) => $q->where('demo', true)->orWhereIn('contract_id', $contracts);
        ReminderDelivery::query()->where($ofDemoContracts)->delete();
        DeadlineTask::query()->where($ofDemoContracts)->delete();
        TrackedDocument::query()->where($ofDemoContracts)->delete();
        ContractDocument::query()->where($ofDemoContracts)->delete();
        Contract::query()->where('demo', true)->delete();
        Partner::query()->where('demo', true)->delete();
        Category::query()->where('demo', true)->delete();
        DB::table('sessions')->whereIn('user_id', $users)->delete();
        User::query()->where('demo', true)->delete();

        // The organisation name goes back to empty, unless someone has changed it since.
        $settings = Setting::query()->where('demo', true)->first();
        if ($settings !== null) {
            $settings->forceFill([
                'organization_name' => in_array($settings->organization_name, self::ORGANIZATION, true) ? null : $settings->organization_name,
                'demo' => false,
            ])->save();
        }
    }

    /** An empty organisation name in the settings gets the demo company's name. */
    private function fillOrganization(string $locale): void
    {
        $settings = Setting::current();
        if (trim((string) $settings->organization_name) === '') {
            $settings->forceFill(['organization_name' => self::ORGANIZATION[$locale] ?? self::ORGANIZATION['en'], 'demo' => true])->save();
        }
    }
}
