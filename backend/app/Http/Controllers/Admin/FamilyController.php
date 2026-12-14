<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Services\CatalogExporter;
use App\Services\Family\FamilyFeed;
use App\Services\Family\FamilyForm;
use App\Services\Family\FamilyHub;
use App\Services\Family\FamilyLooks;
use App\Services\Family\FamilyShape;
use App\Services\Family\FamilyShops;
use App\Services\Family\FamilySnapshot;
use App\Services\Family\FamilyToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «المزيد ← عائلة المتاجر» (docs/FAMILY.md). The settings live in the hub (Rafeeq) and are the same for the three shops: this screen
 * reads them from there and saves them there, one part at a time. Only the switch at the top is Floréa's own.
 */
class FamilyController extends Controller
{
    use Responds;

    private const DOWN = 'مش قادرين نوصل لرفيق دلوقتي (إعدادات العائلة محفوظة هناك). المتجر شغّال بآخر نسخة عنده. جرّب تاني بعد شوية.';

    public function __construct(private FamilyHub $hub, private FamilySnapshot $snapshot) {}

    public function edit()
    {
        [$state, $problem] = $this->state();
        $row = $this->snapshot->row();

        return view('admin.family', [
            'tab' => 'more',
            'on' => (bool) Setting::current()->family_enabled,
            'missing' => FamilyHub::missing(),
            'signed' => FamilyToken::ready(),
            'fetched' => $row['fetched_at'],
            'fresh' => $row['fetched_at'] !== null && $row['fetched_at']->gte(now()->subHours((int) config('family.max_age_hours'))),
            'problem' => $problem,
            'boot' => $state === null ? null : [
                'state' => $state,
                'me' => FamilyShops::me(),
                'shops' => collect(FamilyShops::ids())->mapWithKeys(fn ($id) => [$id => FamilyShops::name($id)])->all(),
                // names for what is already linked to one of this store's own products or categories
                'products' => Product::query()->pluck('name_ar', 'id'),
                'categories' => Category::query()->pluck('name_ar', 'id'),
                'photos' => $this->photos(),
                'url' => url('/admin/family'),
                // the pictures of the looks this store has the files of
                'looks' => collect($state['looks']['items'] ?? [])->pluck('slug')->filter(fn ($slug) => is_string($slug))->mapWithKeys(fn ($slug) => [$slug => ($f = FamilyLooks::files($slug))
                    ? ['image' => rtrim((string) config('florea.store_url'), '/').'/'.FamilyLooks::DIR."/{$slug}/base-800.webp?v={$f['v']}", 'labels' => array_map(fn ($l) => $l['label']['ar'], $f['layers'])] : null]),
            ],
        ]);
    }

    /** This store's own switch: everything of the family off here, whatever the hub says. */
    public function local(Request $request)
    {
        $on = $request->boolean('on');
        Setting::current()->update(['family_enabled' => $on]);
        if ($on) {
            $this->snapshot->sync();
        }

        return $this->saved($request, $on ? 'اتفتحت عائلة المتاجر في فلوريا. اللي مشغّله تحت هيظهر خلال دقيقة' : 'اتقفلت عائلة المتاجر في فلوريا. مفيش حاجة منها هتظهر للزوار', url('/admin/family'));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['part' => ['required', 'in:'.implode(',', [...FamilyShape::SECTIONS, 'looks', 'home'])], 'base_version' => ['required', 'integer', 'min:0'], 'data' => ['required', 'array']]);
        $form = new FamilyForm;
        // read as sent: the names are ours, and true, false and null must stay what they are
        $body = $form->part($data['part'], (array) json_decode($request->getContent(), true)['data']);
        if ($form->errors) {
            return $this->wrong($form->errors);
        }
        try {
            $response = $this->hub->save(['base_version' => $data['base_version'], 'actor' => (string) $request->user()->name, $data['part'] => $body]);
        } catch (ConnectionException) {
            return response()->json(['message' => 'ماتحفظش: '.self::DOWN], 503);
        }
        $json = FamilyHub::json($response);
        if ($response->status() === 422) {
            return $this->wrong(collect((array) ($json['errors'] ?? []))
                ->mapWithKeys(fn ($m, $key) => [preg_replace('/^'.$data['part'].'\./', '', (string) $key) => $this->arabic(is_array($m) ? ($m[0] ?? '') : $m)])->all(), $this->arabic($json['message'] ?? ''));
        }
        if ($response->status() === 409 && $json !== null && is_int($json['version'] ?? null)) {
            return response()->json(['message' => 'حد عدّل في إعدادات العائلة وإنت فاتح الشاشة دي، فتعديلك لسه ماتحفظش.', 'state' => $json], 409);
        }
        if (! $response->successful() || $json === null) {
            return response()->json(['message' => 'ماتحفظش: '.$this->refusal($response->status())], 502);
        }
        // the answer is the new copy: shown from now, without waiting for the next pull
        if (! $this->snapshot->store($json)) {
            $this->snapshot->sync();
        }

        return response()->json(['message' => 'اتحفظ، وهيظهر في فلوريا خلال دقيقة وفي المتجرين التانيين خلال ١٠ دقايق', 'state' => $json]);
    }

    /** Search in one shop's products, with photos, through the hub. */
    public function products(Request $request): JsonResponse
    {
        $shop = $request->query('shop');
        abort_unless(FamilyShops::known($shop), 422);
        try {
            $response = $this->hub->products($shop, mb_substr(trim((string) $request->query('q')), 0, 100));
        } catch (ConnectionException) {
            return response()->json(['message' => self::DOWN], 503);
        }
        $json = $response->successful() ? FamilyHub::json($response) : null;
        if (! is_array($json['products'] ?? null)) {
            return response()->json(['message' => 'مش قادرين نجيب منتجات '.FamilyShops::name($shop).' دلوقتي. جرّب تاني بعد شوية.'], 502);
        }
        $products = array_values(array_filter(array_map(fn ($p) => FamilyShape::product($p, $shop), $json['products'])));

        return response()->json(['products' => array_map(fn ($p) => $p + ['shop' => $shop], $products)]);
    }

    /** @return array{0: ?array, 1: ?string} the hub's state, or why it is not here */
    private function state(): array
    {
        if (! FamilyHub::ready()) {
            return [null, null];
        }
        try {
            $response = $this->hub->state();
        } catch (ConnectionException) {
            return [null, self::DOWN];
        }
        $json = $response->successful() ? FamilyHub::json($response) : null;
        if ($json === null) {
            return [null, $this->refusal($response->status())];
        }
        // the shape the pages need is the shape this screen needs
        return FamilyShape::snapshot($json) === null ? [null, 'رفيق رد بشكل مش مفهوم. غالبًا واحد من المتجرين محتاج تحديث.'] : [$json, null];
    }

    /** This store's own photos, for seeing a card's product beside the page it will be on: each product's, and a category's first. */
    private function photos(): array
    {
        $out = ['product' => [], 'category' => []];
        foreach (app(CatalogExporter::class)->toArray()['products'] as $p) {
            $out['product'][$p['id']] = $image = app(FamilyFeed::class)->image($p['images'][0]);
            $out['category'][$p['cat']] ??= $image;
        }

        return $out;
    }

    private function refusal(int $status): string
    {
        return in_array($status, [401, 403], true) ? 'رفيق رفض المفتاح. قيمة FAMILY_KEY في ملف ‎.env هنا لازم تكون نفس المفتاح اللي رفيق عامله لفلوريا.' : self::DOWN;
    }

    private function wrong(array $errors, string $message = ''): JsonResponse
    {
        return response()->json(['message' => $message !== '' && $errors === [] ? $message : 'ماتحفظش: فيه حاجة محتاجة تتظبط تحت.', 'errors' => (object) $errors], 422);
    }

    /** The hub writes its messages in Arabic; one that is not is of no use to the owner. */
    private function arabic(mixed $message): string
    {
        return is_string($message) && preg_match('/\p{Arabic}/u', $message) ? mb_substr($message, 0, 300) : 'رفيق ماقبلش القيمة دي. راجعها.';
    }
}
