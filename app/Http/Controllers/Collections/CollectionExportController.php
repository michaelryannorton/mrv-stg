<?php

namespace App\Http\Controllers\Collections;

use App\Http\Controllers\Arts\ArtworkController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\FindHelp\HelpResourceController;
use App\Http\Controllers\Galleries\GalleryController;
use App\Http\Controllers\Leaders\LeaderGuideController;
use App\Http\Controllers\Markets\MarketController;
use App\Http\Controllers\Museums\MuseumController;
use App\Http\Controllers\Outdoors\OutingController;
use App\Models\DataExportLog;
use App\Support\Collections\CollectionAccess;
use App\Support\Collections\Collections;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The only way to download a collection's records. Administrators only (`data.export`), after confirming their password, and every download
 * is written to the export log. The staff lists show 40 records a page and have no download of their own.
 */
class CollectionExportController extends Controller
{
    /** Downloads one person may make in an hour. */
    private const PER_HOUR = 10;

    private const CONTROLLERS = [
        'outdoors' => OutingController::class,
        'galleries' => GalleryController::class,
        'find-help' => HelpResourceController::class,
        'lead-a-group' => LeaderGuideController::class,
        'museums' => MuseumController::class,
        'markets' => MarketController::class,
        'public-art' => ArtworkController::class,
    ];

    /** Left out of a download: the import's bookkeeping, which is large and not a fact about the place. */
    private const LEFT_OUT = ['import_snapshot'];

    public function __invoke(Request $request, string $collection): StreamedResponse
    {
        $user = $request->user();
        abort_unless(Collections::has($collection) && CollectionAccess::canExport($user), 403);
        $data = $request->validate(['format' => ['nullable', 'in:csv,json'], 'whole' => ['nullable', 'boolean']]);
        $format = $data['format'] ?? 'csv';

        $limiter = "collection-export:{$user->id}";
        if (RateLimiter::tooManyAttempts($limiter, self::PER_HOUR)) {
            abort(429, 'Too many downloads this hour. Try again later.');
        }
        RateLimiter::hit($limiter, 3600);

        $query = $request->boolean('whole') ? Collections::get($collection)->query() : app(self::CONTROLLERS[$collection])->exportQuery($request);
        $rows = $query->orderBy('id')->get()->map(fn ($r) => collect($r->toArray())->except(self::LEFT_OUT)->all())->all();

        $filter = $request->boolean('whole') ? ['whole' => true] : $request->except(['format', 'whole', 'page']);
        DataExportLog::create(['user_id' => $user->id, 'collection' => $collection, 'format' => $format, 'filter' => $filter, 'rows' => count($rows), 'ip' => $request->ip()]);

        $name = "{$collection}-".now('America/Los_Angeles')->format('Y-m-d-Hi');

        return $format === 'json' ? $this->json($name, $rows) : $this->csv($name, $rows);
    }

    /** @param list<array<string, mixed>> $rows */
    private function json(string $name, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            echo json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, "{$name}.json", $this->headers('application/json'));
    }

    /** @param list<array<string, mixed>> $rows */
    private function csv(string $name, array $rows): StreamedResponse
    {
        $head = $rows === [] ? [] : array_keys($rows[0]);

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $head, ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => self::cell(is_scalar($v) || $v === null ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), $row), ',', '"', '');
            }
            fclose($out);
        }, "{$name}.csv", $this->headers('text/csv; charset=UTF-8'));
    }

    /** @return array<string, string> */
    private function headers(string $type): array
    {
        return ['Content-Type' => $type, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff'];
    }

    /** A spreadsheet runs a cell that begins like a formula, and these cells hold what people typed. */
    private static function cell(string $value): string
    {
        return preg_match('/^\s*[=+\-@]|^[\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
