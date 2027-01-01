<?php

namespace App\Http\Controllers;

use App\Documents\SuiteDocuments;
use App\Enums\ContractStatus;
use App\Enums\RenewalType;
use App\Http\Requests\ContractRequest;
use App\Invoices\SuiteInvoices;
use App\Models\Category;
use App\Models\Contract;
use App\Models\Partner;
use App\Models\Setting;
use App\Models\User;
use App\Reminders\ReminderSender;
use App\Tasks\SuiteTasks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ContractController extends Controller
{
    public const PER_PAGE = 25;

    /** Sort keys and their columns. */
    private const SORTS = [
        'deadline' => 'next_deadline_on',
        'title' => 'title',
        'end' => 'current_term_end',
        'created' => 'created_at',
    ];

    public function index(Request $request): View
    {
        $filters = self::filters($request);
        $contracts = self::filteredQuery($request->user(), $filters)
            ->with(['partner', 'category', 'owner'])
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('contracts.index', [
            'contracts' => $contracts,
            'filters' => $filters,
            'categories' => Category::query()->orderBy('name')->get(),
            'owners' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Contract::class);
        $contract = new Contract([
            'renewal_type' => RenewalType::Automatic,
            'renewal_period_months' => 12,
            'start_date' => today(),
            'owner_id' => $request->user()->id,
        ]);
        if ($request->filled('partner')) {
            $contract->partner_id = Partner::query()->whereKey($request->integer('partner'))->value('id');
        }

        return view('contracts.form', $this->formData($contract));
    }

    public function store(ContractRequest $request): RedirectResponse
    {
        Gate::authorize('create', Contract::class);
        $contract = DB::transaction(function () use ($request) {
            $contract = new Contract($request->contractAttributes());
            $contract->created_by = $request->user()->id;
            $contract->save();
            $contract->documents()->createMany($request->documents());

            return $contract;
        });

        return redirect()->route('contracts.show', $contract)->with('status', __('contracts.created'));
    }

    /**
     * The contract's page. With SUITE_TASK_URLS, the status of its deadlines' tasks in other suite apps is brought up
     * to date first (see App\Tasks\SuiteTasks), and `task=<type>:<date>` opens "Send as a task" for that deadline with
     * the targets of the other apps. With SUITE_DOCUMENTS_URL, the status of the documents it requires is brought up to
     * date the same way (see App\Documents\SuiteDocuments), and `document=add` opens "Add a document".
     */
    public function show(Request $request, Contract $contract, ReminderSender $sender, SuiteTasks $tasks, SuiteDocuments $documents, SuiteInvoices $invoices): View
    {
        Gate::authorize('view', $contract);
        $cleared = $tasks->refresh($request, $contract);
        if ($cleared !== []) {
            $contract->refresh();
        }
        $documents->refresh($request, $contract);
        $contract->load(['partner', 'category', 'owner', 'creator', 'documents', 'deadlineTasks.sender', 'trackedDocuments.adder']);

        $user = $request->user();
        $canSend = $user instanceof User && SuiteTasks::allowed($user, $contract);
        $sending = $canSend ? SuiteTasks::find($contract, $request->query('task')) : null;
        $canAddDocuments = $user instanceof User && SuiteDocuments::allowed($user, $contract);

        $canInvoice = $user instanceof User && SuiteInvoices::allowed($user, $contract);

        return view('contracts.show', [
            'contract' => $contract,
            'schedule' => $contract->schedule(),
            'settings' => Setting::current(),
            'deliveries' => $contract->reminderDeliveries()->latest('id')->limit(20)->get(),
            'recipients' => $sender->recipients($contract, $sender->admins()),
            'canSendTasks' => $canSend,
            'sendable' => $canSend ? array_map(fn ($d) => SuiteTasks::key($d), SuiteTasks::sendable($contract)) : [],
            'sending' => $sending,
            'taskGone' => $canSend && $request->query->has('task') && $sending === null,
            'targets' => $sending !== null ? $tasks->targets($request) : null,
            'cleared' => $cleared,
            'canAddDocuments' => $canAddDocuments,
            'documentTargets' => $canAddDocuments && $request->query('document') === 'add' ? $documents->targets($request) : null,
            'canInvoice' => $canInvoice,
            'invoiceOffer' => $canInvoice && $contract->partner !== null && $request->query('invoice') === 'choose' ? $invoices->offer($request, $contract) : null,
        ]);
    }

    public function edit(Contract $contract): View
    {
        Gate::authorize('update', $contract);
        $contract->load('documents');

        return view('contracts.form', $this->formData($contract));
    }

    public function update(ContractRequest $request, Contract $contract): RedirectResponse
    {
        Gate::authorize('update', $contract);
        DB::transaction(function () use ($request, $contract) {
            $contract->update($request->contractAttributes());
            $contract->documents()->delete();
            $contract->documents()->createMany($request->documents());
        });

        return redirect()->route('contracts.show', $contract)->with('status', __('contracts.updated'));
    }

    public function destroy(Contract $contract): RedirectResponse
    {
        Gate::authorize('delete', $contract);
        $contract->delete();

        return redirect()->route('contracts.index')->with('status', __('contracts.deleted'));
    }

    /**
     * Filters from the query string, validated against the allowed values.
     *
     * @return array{q: string, category: int|null, partner: int|null, status: string, type: string, owner: string, due: int|null, sort: string, archived: bool}
     */
    public static function filters(Request $request): array
    {
        $due = $request->integer('due');

        return [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 100),
            'category' => $request->integer('category') ?: null,
            'partner' => $request->integer('partner') ?: null,
            'status' => in_array($request->query('status'), [...array_column(ContractStatus::cases(), 'value'), 'open'], true) ? (string) $request->query('status') : 'open',
            'type' => RenewalType::tryFrom((string) $request->query('type'))->value ?? '',
            'owner' => $request->query('owner') === 'me' ? 'me' : '',
            'due' => in_array($due, [30, 90, 365], true) ? $due : null,
            'sort' => array_key_exists((string) $request->query('sort'), self::SORTS) ? (string) $request->query('sort') : 'deadline',
            'archived' => $request->boolean('archived'),
        ];
    }

    /**
     * @param  array{q: string, category: int|null, partner: int|null, status: string, type: string, owner: string, due: int|null, sort: string, archived: bool}  $filters
     * @return Builder<Contract>
     */
    public static function filteredQuery(User $user, array $filters): Builder
    {
        $query = Contract::query()->visibleTo($user)->search($filters['q']);
        $filters['archived'] ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');

        if ($filters['status'] === 'open') {
            $query->where('status', '!=', ContractStatus::Ended->value);
        } else {
            $query->where('status', $filters['status']);
        }
        $query
            ->when($filters['category'], fn (Builder $q, int $id) => $q->where('category_id', $id))
            ->when($filters['partner'], fn (Builder $q, int $id) => $q->where('partner_id', $id))
            ->when($filters['type'], fn (Builder $q, string $type) => $q->where('renewal_type', $type))
            ->when($filters['owner'] === 'me', fn (Builder $q) => $q->where('owner_id', $user->id))
            ->when($filters['due'], fn (Builder $q, int $days) => $q->whereNotNull('next_deadline_on')->where('next_deadline_on', '<=', today()->addDays($days)->toDateString()));

        $column = self::SORTS[$filters['sort']];
        if ($filters['sort'] === 'deadline' || $filters['sort'] === 'end') {
            // Contracts without a date last, on every database.
            $query->orderByRaw("CASE WHEN {$column} IS NULL THEN 1 ELSE 0 END")->orderBy($column);
        } else {
            $query->orderBy($column, $filters['sort'] === 'created' ? 'desc' : 'asc');
        }

        return $query->orderBy('title')->orderBy('id');
    }

    /** @return array<string, mixed> */
    private function formData(Contract $contract): array
    {
        return [
            'contract' => $contract,
            'partners' => Partner::query()->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'owners' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'settings' => Setting::current(),
        ];
    }
}
