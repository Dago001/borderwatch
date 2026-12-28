<?php

declare(strict_types=1);

namespace App\Modules\Geospatial\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class GeospatialController extends Controller
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /**
     * Permission-aware MySQL 8.4 Spatial incident query.
     * Supports radius search (lat, lon, radius_km) via ST_Distance_Sphere on SRID 4326
     * and bounding-box filtering (min_lat, max_lat, min_lon, max_lon).
     * Users without incidents.review receive approximate (~1.1 km) coordinates.
     */
    public function incidents(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['sometimes', 'numeric', 'between:-90,90'],
            'lon' => ['sometimes', 'numeric', 'between:-180,180'],
            'radius_km' => ['sometimes', 'numeric', 'min:0.1', 'max:500'],
            'min_lat' => ['sometimes', 'numeric', 'between:-90,90'],
            'max_lat' => ['sometimes', 'numeric', 'between:-90,90'],
            'min_lon' => ['sometimes', 'numeric', 'between:-180,180'],
            'max_lon' => ['sometimes', 'numeric', 'between:-180,180'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'category' => ['sometimes', 'string', 'max:64'],
        ]);

        $canSeeExact = $this->tenantContext->membership()?->hasPermission('incidents.review') ?? false;

        $query = Incident::query()
            ->with(['category', 'currentStage', 'location'])
            ->whereHas('location');

        if (! empty($validated['category'])) {
            $query->whereHas('category', fn ($q) => $q->where('code', $validated['category']));
        }
        if (! empty($validated['from'])) {
            $query->where('occurred_at', '>=', $validated['from']);
        }
        if (! empty($validated['to'])) {
            $query->where('occurred_at', '<=', $validated['to']);
        }

        if (isset($validated['lat'], $validated['lon'], $validated['radius_km'])) {
            $wkt = sprintf('POINT(%.7F %.7F)', (float) $validated['lon'], (float) $validated['lat']);
            $radiusMeters = (float) $validated['radius_km'] * 1000.0;

            $query->whereHas('location', function ($q) use ($wkt, $radiusMeters): void {
                $q->whereRaw(
                    "ST_Distance_Sphere(coordinates, ST_GeomFromText(?, 4326, 'axis-order=long-lat')) <= ?",
                    [$wkt, $radiusMeters],
                );
            });
        }

        if (isset($validated['min_lat'], $validated['max_lat'], $validated['min_lon'], $validated['max_lon'])) {
            $query->whereHas('location', function ($q) use ($validated): void {
                $q->whereBetween('latitude', [$validated['min_lat'], $validated['max_lat']])
                    ->whereBetween('longitude', [$validated['min_lon'], $validated['max_lon']]);
            });
        }

        $features = $query->orderByDesc('occurred_at')->limit(200)->get()->map(function (Incident $incident) use ($canSeeExact): array {
            $lat = (float) $incident->location->latitude;
            $lon = (float) $incident->location->longitude;

            return [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [
                        $canSeeExact ? $lon : round($lon, 2),
                        $canSeeExact ? $lat : round($lat, 2),
                    ],
                ],
                'properties' => [
                    'incident_uuid' => $incident->uuid,
                    'reference_number' => $incident->reference_number,
                    'title' => $incident->title,
                    'category_code' => $incident->category?->code,
                    'category_name' => $incident->category?->name,
                    'stage_code' => $incident->currentStage?->code,
                    'border_area' => $incident->border_area,
                    'administrative_region' => $incident->administrative_region,
                    'occurred_at' => $incident->occurred_at?->toISOString(),
                    'precision_level' => $canSeeExact ? $incident->location->precision_level : 'approximate',
                ],
            ];
        })->values()->all();

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
            'meta' => [
                'count' => count($features),
                'coordinate_precision' => $canSeeExact ? 'exact' : 'approximate',
                'srid' => 4326,
            ],
        ]);
    }

    public function regionalSummary(): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->tenantId();

        $rows = DB::table('incidents')
            ->selectRaw("COALESCE(administrative_region, 'Unspecified') AS region, COALESCE(border_area, 'Unspecified') AS border_area, COUNT(*) AS incident_count")
            ->where('tenant_id', $tenantId)
            ->groupBy('region', 'border_area')
            ->orderByDesc('incident_count')
            ->limit(50)
            ->get();

        return response()->json(['data' => $rows]);
    }
}
