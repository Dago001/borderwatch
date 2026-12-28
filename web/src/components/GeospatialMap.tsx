"use client";

import React, { useEffect, useRef } from "react";
import "leaflet/dist/leaflet.css";
import { DataTable, type DataTableColumn } from "@/components/ui/DataTable";

export interface GeoIncidentFeature {
  type: "Feature";
  geometry: {
    type: "Point";
    coordinates: [number, number]; // [lon, lat]
  };
  properties: {
    incident_uuid: string;
    reference_number: string;
    title: string;
    category_name?: string;
    stage_code?: string;
    border_area?: string | null;
    precision_level: string;
    occurred_at?: string;
  };
}

interface GeospatialMapProps {
  features: GeoIncidentFeature[];
  tileUrl?: string;
  tileAttribution?: string;
}

/**
 * Leaflet geospatial map with configurable tile provider (for sovereign/on-prem tile servers)
 * and a semantic tabular alternative for screen-reader & low-bandwidth accessibility (WCAG 1.1.1).
 */
export function GeospatialMap({
  features,
  tileUrl = process.env.NEXT_PUBLIC_MAP_TILE_URL || "",
  tileAttribution = "Configurable map tile provider (verify tenant licensing before enabling external tiles)",
}: GeospatialMapProps) {
  const containerRef = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    let mapInstance: { remove: () => void } | null = null;
    let cancelled = false;

    async function initMap() {
      if (!containerRef.current || typeof window === "undefined") return;
      const L = await import("leaflet");
      if (cancelled || !containerRef.current) return;

      const defaultCenter: [number, number] =
        features.length > 0
          ? [features[0].geometry.coordinates[1], features[0].geometry.coordinates[0]]
          : [9.082, 8.6753];

      const map = L.map(containerRef.current, {
        center: defaultCenter,
        zoom: features.length > 0 ? 7 : 5,
      });
      mapInstance = map;

      if (tileUrl) {
        L.tileLayer(tileUrl, { attribution: tileAttribution, maxZoom: 18 }).addTo(map);
      }

      for (const f of features) {
        const [lon, lat] = f.geometry.coordinates;
        L.circleMarker([lat, lon], {
          radius: 7,
          weight: 2,
          color: "#1B365D",
          fillOpacity: 0.75,
        })
          .bindPopup(
            `${f.properties.reference_number}: ${f.properties.title} (${f.properties.precision_level})`,
          )
          .addTo(map);
      }
    }

    void initMap();
    return () => {
      cancelled = true;
      mapInstance?.remove();
    };
  }, [features, tileUrl, tileAttribution]);

  const columns: Array<DataTableColumn<GeoIncidentFeature>> = [
    {
      key: "ref",
      header: "Reference",
      render: (f) => <span className="bw-mono">{f.properties.reference_number}</span>,
    },
    { key: "title", header: "Incident", render: (f) => f.properties.title },
    {
      key: "area",
      header: "Border Area",
      render: (f) => f.properties.border_area || "Unspecified",
    },
    {
      key: "coords",
      header: "Coordinates (WGS 84)",
      render: (f) => (
        <span className="bw-mono">
          {f.geometry.coordinates[1].toFixed(4)}, {f.geometry.coordinates[0].toFixed(4)} (
          {f.properties.precision_level})
        </span>
      ),
    },
  ];

  return (
    <div style={{ display: "grid", gap: "1rem" }}>
      <div
        ref={containerRef}
        role="region"
        aria-label="Geospatial incident map"
        style={{
          inlineSize: "100%",
          blockSize: "22rem",
          border: "1px solid var(--bw-color-border)",
          borderRadius: "var(--bw-radius-md)",
          backgroundColor: "var(--bw-color-surface-muted)",
        }}
      />
      {!tileUrl ? (
        <p style={{ margin: 0, fontSize: "0.8125rem", color: "var(--bw-color-text-secondary)" }}>
          External map tiles are disabled by default to protect sensitive coordinates. Configure{" "}
          <code className="bw-mono">NEXT_PUBLIC_MAP_TILE_URL</code> with an approved tile server for your tenant deployment.
        </p>
      ) : null}

      <DataTable
        caption="Geospatial Incident Coordinates (Accessible Table View)"
        columns={columns}
        rows={features}
        rowKey={(f) => f.properties.incident_uuid}
        emptyMessage="No geolocated incidents loaded for the active tenant and filters."
      />
    </div>
  );
}
