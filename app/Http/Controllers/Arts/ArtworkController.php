<?php

namespace App\Http\Controllers\Arts;

use App\Http\Controllers\Controller;
use App\Models\Artist;
use App\Models\ArtPicture;
use App\Models\Artwork;
use App\Support\ArtForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Administrators and editors (art.manage): the artworks. Nothing is deleted here; a work can be hidden. */
class ArtworkController extends Controller
{
    private const TEXT_FIELDS = [
        'subtype' => 150, 'venue' => 200, 'address' => 250, 'access' => 150, 'access_notes' => 500, 'setting' => 80, 'year' => 20,
        'materials' => 250, 'dimensions' => 200, 'credit' => 200, 'program' => 200, 'commissioned_by' => 250, 'hosted_by' => 200,
        'funded_by' => 250,
    ];

    public function index(): Response
    {
        $works = Artwork::query()->withCount('pictures')->with('artists:artists.id,name')->orderBy('title')->get();

        return Inertia::render('arts/artworks/index', [
            'artworks' => $works->map(fn (Artwork $work) => [
                'id' => $work->id,
                'code' => $work->code,
                'title' => $work->title,
                'town' => $work->town,
                'type' => $work->type,
                'artists' => $work->artists->pluck('name')->implode(', ') ?: $work->credit,
                'pictures' => $work->pictures_count,
                'hidden' => $work->is_hidden,
                'withheld' => $work->is_withheld,
            ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(Artwork $artwork): Response
    {
        return $this->form($artwork);
    }

    public function store(Request $request): RedirectResponse
    {
        $artwork = DB::transaction(function () use ($request) {
            [$columns, $artists] = $this->validated($request);

            $work = Artwork::create($columns + ['code' => Str::upper(Str::random(12))]);
            $work->update(['code' => 'W'.str_pad((string) $work->id, 4, '0', STR_PAD_LEFT)]);
            $this->link($work, $artists);

            return $work;
        });

        return redirect()->route('arts.artworks.edit', $artwork)->with('success', 'Artwork added. Add its pictures below.');
    }

    public function update(Request $request, Artwork $artwork): RedirectResponse
    {
        DB::transaction(function () use ($request, $artwork) {
            [$columns, $artists] = $this->validated($request);
            $artwork->update($columns);
            $this->link($artwork, $artists);
        });

        return back()->with('success', 'Artwork saved.');
    }

    private function form(?Artwork $work): Response
    {
        $work?->load(['artists:artists.id,name', 'pictures.media']);

        return Inertia::render('arts/artworks/edit', [
            'artwork' => $work ? [
                'id' => $work->id,
                'code' => $work->code,
                'title' => $work->title,
                'type' => $work->type,
                'town' => $work->town,
                ...array_combine(array_keys(self::TEXT_FIELDS), array_map(fn (string $field) => (string) $work->{$field}, array_keys(self::TEXT_FIELDS))),
                'latitude' => $work->latitude === null ? '' : (string) $work->latitude,
                'longitude' => $work->longitude === null ? '' : (string) $work->longitude,
                'precision' => $work->precision ?? '',
                'status' => $work->status,
                'description' => (string) $work->description,
                'themes' => implode(', ', $work->themes ?? []),
                'sources' => ArtForm::toText($work->sources, 'title'),
                'route66' => $work->route66,
                'is_hidden' => $work->is_hidden,
                'is_withheld' => $work->is_withheld,
                'artist_ids' => $work->artists->pluck('id'),
            ] : null,
            'pictures' => $work ? $work->pictures->map(fn (ArtPicture $picture) => PictureController::row($picture)) : [],
            'artists' => Artist::orderBy('name')->get(['id', 'name']),
            'types' => Artwork::TYPES,
            'statuses' => array_map(fn (string $words) => $words ?: 'There (as far as we know)', Artwork::STATUSES),
            'towns' => Artwork::distinct()->orderBy('town')->pluck('town'),
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: list<int>} the artwork's columns and the ids of its artists, in order */
    private function validated(Request $request): array
    {
        $rules = [
            'title' => 'required|string|max:200',
            'type' => ['required', Rule::in(Artwork::TYPES)],
            'town' => 'required|string|max:80',
            'status' => ['required', Rule::in(array_keys(Artwork::STATUSES))],
            'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude',
            'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
            'precision' => ['nullable', Rule::in(Artwork::PRECISIONS)],
            'description' => 'nullable|string|max:5000',
            'themes' => 'nullable|string|max:500',
            'sources' => 'nullable|string|max:5000',
            'route66' => 'boolean',
            'is_hidden' => 'boolean',
            'is_withheld' => 'boolean',
            'artist_ids' => 'array|max:20',
            'artist_ids.*' => 'integer|distinct|exists:artists,id',
        ];
        foreach (self::TEXT_FIELDS as $field => $length) {
            $rules[$field] = "nullable|string|max:{$length}";
        }
        $data = $request->validate($rules);

        $columns = array_intersect_key($data, array_flip(['title', 'type', 'town', 'status', 'description', 'route66', 'is_hidden', 'is_withheld']));
        foreach (array_keys(self::TEXT_FIELDS) as $field) {
            $columns[$field] = (string) ($data[$field] ?? '');
        }
        $columns['latitude'] = $data['latitude'] ?? null;
        $columns['longitude'] = $data['longitude'] ?? null;
        // A point typed in without saying how good it is counts as recorded.
        $columns['precision'] = $columns['latitude'] === null ? null : ($data['precision'] ?? 'recorded');
        $columns['themes'] = array_values(array_filter(array_map('trim', explode(',', (string) ($data['themes'] ?? '')))));
        $columns['sources'] = array_map(
            fn (array $line) => ['title' => $line[0] ?: ArtForm::siteName($line[1]), 'url' => $line[1]],
            ArtForm::linkLines($data['sources'] ?? '', 'sources'),
        );

        return [$columns, array_values(array_map('intval', $data['artist_ids'] ?? []))];
    }

    /** @param  list<int>  $artists */
    private function link(Artwork $work, array $artists): void
    {
        $work->artists()->sync(array_combine($artists, array_map(fn (int $position) => ['position' => $position], array_keys($artists))));
    }
}
