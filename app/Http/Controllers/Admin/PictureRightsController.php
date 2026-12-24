<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArtPicture;
use App\Models\DataExportLog;
use App\Models\ListingPicture;
use App\Support\Collections\CollectionAccess;
use App\Support\Collections\Collections;
use App\Support\Pictures\PictureRights;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Administrators only: every picture of a collection with its rights record, the ones nobody has looked at, the non-commercial ones and the
 * ones whose permission ends. Pictures are changed on their record's own screen; here an administrator confirms or withdraws a clearing in bulk.
 */
class PictureRightsController extends Controller
{
    private const PER_PAGE = 40;

    private const PER_HOUR = 10;

    /** @var array<string, array{label: string, model: class-string<Model>}> */
    private const COLLECTIONS = [
        'museums' => ['label' => 'Museums', 'model' => ListingPicture::class],
        'public-art' => ['label' => 'Public Art', 'model' => ArtPicture::class],
    ];

    private const FLAGS = [
        'at_import' => 'Cleared at import, nobody has looked',
        'ticked_not_cleared' => 'Ticked for the page but not cleared',
        'expired' => 'Permission has ended',
        'expiring' => 'Permission ends within 60 days',
    ];

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $key = $filters['collection'];
        $query = $this->filtered($filters);
        $page = $query->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('admin/picture-rights/index', [
            'rows' => $page->getCollection()->map(fn (Model $p) => $this->row($key, $p))->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
            'filters' => $filters,
            'choices' => [
                'collections' => array_map(fn (array $c) => $c['label'], self::COLLECTIONS),
                'statuses' => PictureRights::STATUSES,
                'bases' => PictureRights::BASES,
                'restrictions' => ['any' => 'Any restriction', 'noncommercial' => 'Non-commercial only', 'sharealike' => 'Share-alike', 'noderivatives' => 'No derivatives'],
                'flags' => self::FLAGS,
            ],
            'counts' => $this->counts($key),
            'canExport' => CollectionAccess::canExport($request->user()),
        ]);
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'collection' => ['required', Rule::in(array_keys(self::COLLECTIONS))],
            'action' => ['required', Rule::in(['confirm', 'withdraw'])],
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'integer',
        ]);
        $model = self::COLLECTIONS[$data['collection']]['model'];
        $today = now('America/Los_Angeles')->toDateString();
        $done = 0;

        foreach ($model::query()->whereIn('id', $data['ids'])->get() as $picture) {
            $before = PictureRights::summary($picture->rights_status, $picture->rights_basis, $picture->approved);
            if ($data['action'] === 'confirm') {
                if ($picture->rights_status !== 'cleared') {
                    continue;
                }
                $picture->update(['rights_source' => 'person', 'rights_checked_by' => $request->user()->id, 'rights_checked_on' => $today]);
            } else {
                if ($picture->rights_status === 'not_checked') {
                    continue;
                }
                $picture->update(['rights_status' => 'not_checked', 'rights_source' => '', 'rights_checked_by' => $request->user()->id, 'rights_checked_on' => $today]);
            }
            $parent = $picture instanceof ListingPicture ? $picture->listing : $picture->artwork;
            PictureRights::history($parent, $picture->id, $before, PictureRights::summary($picture->rights_status, $picture->rights_basis, $picture->approved).($data['action'] === 'confirm' ? ' (confirmed)' : ''), $request->user());
            $done++;
        }

        return back()->with('success', $done === 1 ? 'One picture changed.' : "{$done} pictures changed.");
    }

    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless(CollectionAccess::canExport($user), 403);
        $filters = $this->filters($request);

        $limiter = "collection-export:{$user->id}";
        if (RateLimiter::tooManyAttempts($limiter, self::PER_HOUR)) {
            abort(429, 'Too many downloads this hour. Try again later.');
        }
        RateLimiter::hit($limiter, 3600);

        $rows = $this->filtered($filters)->orderBy('id')->get()->map(fn (Model $p) => $this->exportRow($filters['collection'], $p))->all();
        DataExportLog::create(['user_id' => $user->id, 'collection' => 'picture-rights', 'format' => 'csv', 'filter' => $request->except(['page']), 'rows' => count($rows), 'ip' => $request->ip()]);

        $head = array_keys($rows[0] ?? ['id' => '']);

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $head, ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => preg_match('/^\s*[=+\-@]|^[\t\r]/', (string) $v) === 1 ? "'".$v : (string) $v, $row), ',', '"', '');
            }
            fclose($out);
        }, 'picture-rights-'.now('America/Los_Angeles')->format('Y-m-d-Hi').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array{collection: string, status: string, basis: string, restriction: string, flag: string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'collection' => ['nullable', Rule::in(array_keys(self::COLLECTIONS))],
            'status' => ['nullable', Rule::in(['all', ...array_keys(PictureRights::STATUSES)])],
            'basis' => ['nullable', Rule::in(['all', ...array_keys(PictureRights::BASES)])],
            'restriction' => ['nullable', Rule::in(['all', 'any', 'noncommercial', 'sharealike', 'noderivatives'])],
            'flag' => ['nullable', Rule::in(['all', ...array_keys(self::FLAGS)])],
        ]);

        return [
            'collection' => $data['collection'] ?? 'museums',
            'status' => $data['status'] ?? 'all',
            'basis' => $data['basis'] ?? 'all',
            'restriction' => $data['restriction'] ?? 'all',
            'flag' => $data['flag'] ?? 'all',
        ];
    }

    /** @param array{collection: string, status: string, basis: string, restriction: string, flag: string} $f @return Builder<Model> */
    private function filtered(array $f): Builder
    {
        $model = self::COLLECTIONS[$f['collection']]['model'];
        $today = now('America/Los_Angeles')->toDateString();
        $query = $model::query()->with($f['collection'] === 'museums' ? ['listing:id,name', 'media', 'rightsChecker:id,name'] : ['artwork:id,title,code', 'artist:id,name', 'media', 'rightsChecker:id,name']);

        if ($f['status'] !== 'all') {
            $query->where('rights_status', $f['status']);
        }
        if ($f['basis'] !== 'all') {
            $query->where('rights_basis', $f['basis']);
        }
        match ($f['restriction']) {
            'any' => $query->where('rights_restriction', '!=', ''),
            'noncommercial', 'sharealike', 'noderivatives' => $query->where('rights_restriction', 'like', "%{$f['restriction']}%"),
            default => null,
        };
        match ($f['flag']) {
            'at_import' => $query->where('rights_status', 'cleared')->where('rights_source', 'import'),
            'ticked_not_cleared' => $query->where('approved', true)->where('rights_status', '!=', 'cleared'),
            'expired' => $query->whereNotNull('rights_expires_on')->where('rights_expires_on', '<', $today),
            'expiring' => $query->whereNotNull('rights_expires_on')->whereBetween('rights_expires_on', [$today, now('America/Los_Angeles')->addDays(60)->toDateString()]),
            default => null,
        };

        return $query;
    }

    /** @return array<string, int> */
    private function counts(string $key): array
    {
        $model = self::COLLECTIONS[$key]['model'];
        $today = now('America/Los_Angeles')->toDateString();
        $records = Collections::get($key)->query();

        return [
            'pictures' => $model::count(),
            'cleared' => $model::where('rights_status', 'cleared')->count(),
            'not_checked' => $model::where('rights_status', 'not_checked')->count(),
            'waiting' => $model::where('rights_status', 'waiting')->count(),
            'refused' => $model::where('rights_status', 'refused')->count(),
            'at_import' => $model::where('rights_status', 'cleared')->where('rights_source', 'import')->count(),
            'restricted' => $model::where('rights_restriction', '!=', '')->count(),
            'expired' => $model::whereNotNull('rights_expires_on')->where('rights_expires_on', '<', $today)->count(),
            'records' => (clone $records)->count(),
            'records_without_picture' => (clone $records)->whereDoesntHave('pictures', fn ($q) => $q->shown())->count(),
            'public_without_picture' => (clone $records)->where('review_state', 'public')->whereDoesntHave('pictures', fn ($q) => $q->shown())->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function row(string $key, Model $p): array
    {
        $parent = $this->parent($key, $p);

        return [
            'id' => $p->id,
            'url' => $p->media?->url(240) ?? ($p->url ?? ''),
            'record' => $parent['name'],
            'href' => $parent['href'],
            'creator' => $key === 'museums' ? $p->creator : $p->credit,
            'license' => (string) $p->license,
            'approved' => $p->approved,
            'shown' => $p->isShown(),
            'rights' => PictureRights::row($p),
        ];
    }

    /** @return array{name: string, href: string} */
    private function parent(string $key, Model $p): array
    {
        if ($key === 'museums') {
            return ['name' => (string) $p->listing?->name, 'href' => route('museums.manage.edit', $p->listing_id)];
        }

        return $p->artwork_id !== null
            ? ['name' => (string) $p->artwork?->title, 'href' => route('arts.artworks.edit', $p->artwork_id)]
            : ['name' => (string) $p->artist?->name.' (artist)', 'href' => route('arts.artists.edit', $p->artist_id)];
    }

    /** @return array<string, mixed> */
    private function exportRow(string $key, Model $p): array
    {
        $parent = $this->parent($key, $p);

        return [
            'picture_id' => $p->id,
            'record' => $parent['name'],
            'creator_or_credit' => $key === 'museums' ? $p->creator : $p->credit,
            'license' => $p->license,
            'license_url' => $p->license_url,
            'source_address' => $key === 'museums' ? $p->source_url : $p->link,
            'ticked_for_the_page' => $p->approved ? 'yes' : 'no',
            'rights_status' => PictureRights::statusLabel($p->rights_status),
            'rights_basis' => PictureRights::BASES[$p->rights_basis] ?? '',
            'rights_evidence' => $p->rights_evidence,
            'restriction' => $p->rights_restriction,
            'checked_by' => $p->rightsChecker?->name ?? ($p->rights_source === 'import' ? 'cleared at import, nobody named' : ''),
            'checked_on' => $p->rights_checked_on?->toDateString(),
            'permission_ends_on' => $p->rights_expires_on?->toDateString(),
        ];
    }
}
