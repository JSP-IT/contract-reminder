<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Contract;
use App\Models\Partner;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Every page renders for every role in both languages, with the demo data and without untranslated keys. */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    private const KEY_PATTERN = '/\b(?:app|auth|account|admin|calendar|contracts|dashboard|deadlines|enums|errors|mail|partners|validation)\.[a-z_]+(?:\.[a-z_]+)*\b/';

    public static function localesAndRoles(): array
    {
        $cases = [];
        foreach (['fi', 'en'] as $locale) {
            foreach (['admin', 'editor', 'viewer'] as $role) {
                $cases["{$locale} {$role}"] = [$locale, $role];
            }
        }

        return $cases;
    }

    #[DataProvider('localesAndRoles')]
    public function test_pages_render_without_missing_translations(string $locale, string $role): void
    {
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
        config(['app.locale' => $locale]);
        $this->seed(DemoDataSeeder::class);
        $user = User::query()->where('email', "{$role}@example.com")->firstOrFail();

        $contracts = Contract::query()->visibleTo($user)->pluck('id');
        $partner = Partner::query()->firstOrFail();
        $pages = [
            route('dashboard'),
            route('contracts.index'),
            route('contracts.index', ['archived' => 1, 'status' => 'ended', 'q' => 'ä', 'due' => 90, 'sort' => 'title']),
            route('deadlines'),
            route('deadlines', ['range' => 365]),
            route('calendar'),
            route('calendar', ['month' => '2026-05']),
            route('partners.index'),
            route('partners.show', $partner),
            route('account'),
            ...$contracts->map(fn ($id) => route('contracts.show', $id)),
        ];
        if ($user->canEdit()) {
            $pages[] = route('contracts.create');
            $pages[] = route('contracts.edit', $contracts->first());
            $pages[] = route('partners.create');
            $pages[] = route('partners.edit', $partner);
        }
        if ($user->isAdmin()) {
            $pages[] = route('categories.index');
            $pages[] = route('users.index');
            $pages[] = route('users.create');
            $pages[] = route('users.edit', $user);
            $pages[] = route('settings');
        }

        $this->actingAs($user)->withSession(['locale' => $locale]);
        foreach ($pages as $url) {
            $response = $this->get($url);
            $response->assertOk();
            $this->assertNoTranslationKeys($response->getContent(), $url);
        }
        $this->assertGreaterThan(5, Category::query()->count() + count($pages));
    }

    public function test_guest_pages_render_in_both_languages(): void
    {
        foreach (['fi', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            $setup = $this->get(route('setup'))->assertOk();
            $this->assertNoTranslationKeys($setup->getContent(), 'setup');

            User::factory()->create();
            $login = $this->get(route('login'))->assertOk();
            $this->assertNoTranslationKeys($login->getContent(), 'login');
            User::query()->delete();
        }
    }

    public function test_error_pages_are_translated(): void
    {
        $user = $this->viewer(['locale' => 'fi']);
        $response = $this->actingAs($user)->get(route('contracts.show', 999999));
        $response->assertNotFound()->assertSee(__('errors.404.title', [], 'fi'));
        $this->assertNoTranslationKeys($response->getContent(), '404');

        $this->get(route('users.index'))->assertForbidden()->assertSee(__('errors.403.title', [], 'fi'));
    }

    private function assertNoTranslationKeys(string $html, string $url): void
    {
        $text = strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $html) ?? '');
        $this->assertSame(0, preg_match(self::KEY_PATTERN, $text, $match), "Untranslated key \"".($match[0] ?? '')."\" on {$url}");
    }
}
