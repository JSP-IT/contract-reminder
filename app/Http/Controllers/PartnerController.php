<?php

namespace App\Http\Controllers;

use App\Directory\Directory;
use App\Directory\DirectoryResult;
use App\Models\Contract;
use App\Models\Partner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PartnerController extends Controller
{
    private const PHONE = '/^[0-9 +()\-.\/]*$/';

    public function index(Request $request): View
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $user = $request->user();
        $partners = Partner::query()
            ->search($q)
            ->withCount(['contracts' => fn ($c) => $c->visibleTo($user)->current()])
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('partners.index', ['partners' => $partners, 'q' => $q]);
    }

    /**
     * The form of a new partner. With SUITE_DIRECTORY_URL, `lookup` searches the other apps' directories (normally the
     * customers of Customer Management and Quotation Calculator) and `pick` fills in the form with one of the found
     * entries of the app `from`: the search is made again and the entry is taken by its id, so no personal details travel
     * in the address.
     */
    public function create(Request $request, Directory $directory): View
    {
        Gate::authorize('create', Partner::class);

        $partner = new Partner;
        $lookup = self::lookup($request) ?? '';
        $answers = null;
        $found = null;
        $pick = $request->query('pick');
        if (Directory::enabled() && $request->has('lookup')) {
            $answers = $directory->search($request, $lookup, app()->getLocale());
            $from = $request->query('from');
            $found = is_string($pick) ? $answers->with(is_string($from) ? $from : null, $pick) : null;
            if ($found !== null) {
                self::copy($partner, $found, $pick);
            }
        }

        return view('partners.form', [
            'partner' => $partner,
            'directory' => Directory::enabled(),
            'lookup' => $lookup,
            'answers' => $answers,
            'picked' => $found,
            'pickMissing' => $answers !== null && $answers->ok() !== [] && is_string($pick) && $found === null,
        ]);
    }

    /** The words of a search in the other apps' directories, or null when there is none. */
    private static function lookup(Request $request): ?string
    {
        $lookup = $request->input('lookup');

        return $request->has('lookup') ? mb_substr(trim(is_string($lookup) ? $lookup : ''), 0, Directory::MAX_QUERY) : null;
    }

    /** Fills in the partner (unsaved) with the details of the entry, and where they are from. */
    private static function copy(Partner $partner, DirectoryResult $result, string $id): void
    {
        $entry = $result->find($id) ?? $result->entries[0];
        $partner->fill(array_filter([
            'name' => $entry->name,
            'business_id' => $entry->businessId,
            'contact_person' => $entry->contactPerson,
            // Details that the form would not accept are left out rather than refused.
            'email' => filter_var($entry->email, FILTER_VALIDATE_EMAIL) !== false ? $entry->email : '',
            'phone' => preg_match(self::PHONE, $entry->phone) === 1 ? $entry->phone : '',
            // The same lines with other line ends are the same address.
            'address' => $entry->address === str_replace("\r\n", "\n", (string) $partner->address) ? '' : $entry->address,
        ], fn (string $detail) => $detail !== ''));
        $partner->forceFill(['source_app' => $result->app, 'source_id' => $entry->id, 'source_title' => $entry->name, 'source_url' => $entry->url]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Partner::class);
        $source = $this->source($request);
        $partner = new Partner($this->validated($request));
        if (($source['source_app'] ?? null) !== null) {
            $partner->forceFill($source);
        }
        $partner->save();

        return redirect()->route('partners.show', $partner)->with('status', __('partners.created'));
    }

    public function show(Request $request, Partner $partner): View
    {
        $contracts = $partner->contracts()
            ->visibleTo($request->user())
            ->with('category')
            ->orderByRaw('CASE WHEN archived_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('title')
            ->get();

        return view('partners.show', ['partner' => $partner, 'contracts' => $contracts]);
    }

    /**
     * The form of a partner. With `current`, the details that the app they were copied from has now are filled in for the
     * person to check: nothing changes before the form is saved. What that app does not have stays as it is here.
     */
    public function edit(Request $request, Partner $partner, Directory $directory): View
    {
        Gate::authorize('update', $partner);

        $current = null;
        $changed = [];
        if ($request->has('current') && Directory::enabled() && $partner->source_app !== null && $partner->source_id !== null) {
            $current = $directory->current($request, $partner->source_app, $partner->source_id, app()->getLocale());
            if ($current->ok()) {
                self::copy($partner, $current, $partner->source_id);
                $changed = array_values(array_intersect($partner->getFillable(), array_keys($partner->getDirty())));
            }
        }

        return view('partners.form', ['partner' => $partner, 'current' => $current, 'changed' => $changed]);
    }

    public function update(Request $request, Partner $partner): RedirectResponse
    {
        Gate::authorize('update', $partner);
        $partner->fill($this->validated($request));
        // Only the same app's current reference: the form does not move the partner to another app.
        if ($partner->source_app !== null && $request->input('source_app') === $partner->source_app && $request->filled('source_id')) {
            $partner->forceFill($this->source($request));
        }
        $partner->save();

        return redirect()->route('partners.show', $partner)->with('status', __('partners.updated'));
    }

    /**
     * The page for linking a partner that is already here to the customer that it is in another app: the same search as
     * on the form of a new partner. Nothing is asked from the other apps before the person searches.
     */
    public function link(Request $request, Partner $partner, Directory $directory): View|RedirectResponse
    {
        abort_unless(Directory::enabled(), 404);
        Gate::authorize('update', $partner);
        if ($partner->source_id !== null) {
            return redirect()->route('partners.show', $partner)->with('error', __('partners.link.already'));
        }
        $lookup = self::lookup($request);

        return view('partners.link', [
            'partner' => $partner,
            'lookup' => $lookup ?? mb_substr($partner->business_id ?: $partner->name, 0, Directory::MAX_QUERY),
            'answers' => $lookup === null ? null : $directory->search($request, $lookup, app()->getLocale()),
        ]);
    }

    /**
     * Links the partner to the entry `pick` of the app `from`. The search is made again and the reference is taken from
     * its answer, not from the browser. The partner's own details stay as they are. A link to a record is not replaced:
     * it is removed first. A partner copied before the id was kept gets the whole link here.
     */
    public function storeLink(Request $request, Partner $partner, Directory $directory): RedirectResponse
    {
        abort_unless(Directory::enabled(), 404);
        Gate::authorize('update', $partner);
        $lookup = self::lookup($request) ?? '';
        $from = $request->input('from');
        $pick = $request->input('pick');
        $result = is_string($from) && is_string($pick) ? $directory->search($request, $lookup, app()->getLocale())->with($from, $pick) : null;
        $entry = $result?->find((string) $pick);
        if ($result === null || $entry === null) {
            return redirect()->route('partners.link', ['partner' => $partner, 'lookup' => $lookup])->with('error', __('partners.link.failed'));
        }
        // Someone else may have linked it while the other apps were asked.
        if ($partner->refresh()->source_id !== null) {
            return redirect()->route('partners.show', $partner)->with('error', __('partners.link.already'));
        }
        $partner->forceFill(['source_app' => $result->app, 'source_id' => $entry->id, 'source_title' => $entry->name, 'source_url' => $entry->url])->save();

        return redirect()->route('partners.show', $partner)->with('status', __('partners.link.done', ['app' => $result->appName, 'name' => $entry->name]));
    }

    /** Removes the link to the other app, which is not asked or told. The partner's own details stay as they are. */
    public function destroyLink(Partner $partner): RedirectResponse
    {
        Gate::authorize('update', $partner);
        $partner->forceFill(['source_app' => null, 'source_id' => null, 'source_title' => null, 'source_url' => null])->save();

        return redirect()->route('partners.show', $partner)->with('status', __('partners.link.removed'));
    }

    public function destroy(Partner $partner): RedirectResponse
    {
        Gate::authorize('delete', $partner);
        if (Contract::query()->where('partner_id', $partner->id)->exists()) {
            return back()->with('error', __('partners.in_use'));
        }
        $partner->delete();

        return redirect()->route('partners.index')->with('status', __('partners.deleted'));
    }

    /** @return array<string, mixed> Where the details were copied from, in the hidden fields of the form. */
    private function source(Request $request): array
    {
        return $request->validate([
            'source_app' => ['nullable', 'string', 'regex:/^[a-z0-9-]{1,40}$/', 'required_with:source_id,source_title,source_url'],
            'source_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_.:-]{1,80}$/'],
            'source_title' => ['nullable', 'string', 'max:200', 'required_with:source_app'],
            'source_url' => ['nullable', 'string', 'max:500', 'url:http,https', 'required_with:source_app'],
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'business_id' => ['nullable', 'string', 'max:50'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50', 'regex:'.self::PHONE],
            'address' => ['nullable', 'string', 'max:500'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
