# Marine Guard

**Version:** 3.0-snapshot  
**Updated:** 2026-03-15  
**Stack:** PHP 8.x, MySQL 8, HTML, CSS, vanilla JavaScript, Leaflet

---

## Intent Of This File

This file is a reconstruction-grade snapshot of the **current active workspace**.

It documents what exists now, including route behavior, API behavior, planner behavior, data model assumptions, and key UI interactions.

It does not describe planned features as already implemented.

---

## Current Workspace Inventory (Observed)

```text
/
|-- AGENTS.md
|-- USER_GUIDE.md
|-- changes.md
|-- dashboard.php
|-- hash.php
|-- index.php
|-- login.php
|-- logout.php
|-- pattern_lab.php
|-- register.php
|-- sar_cases.php
|-- settings.php
|-- sw.js
|-- api/
|   |-- export.php
|   |-- mission.php
|   |-- pattern.php
|   |-- preferences.php
|   `-- weather.php
|-- config/
|   `-- db.php
|-- css/
|   |-- planner.css
|   `-- style.css
|-- data/
|   `-- bathymetry/
|       `-- bathy_1000m.zip
|-- db/
|   `-- schema.sql
|-- images/
|   |-- background/
|   |   `-- Backdrop.png
|   `-- icon/
|       `-- MCC.png
|-- includes/
|   |-- api.php
|   |-- auth.php
|   |-- footer.php
|   |-- header.php
|   |-- mission_schema.php
|   |-- preferences_schema.php
|   |-- theme.php
|   `-- user_management.php
|-- js/
|   |-- assets.js
|   |-- drift.js
|   |-- export.js
|   |-- map.js
|   |-- mission-form.js
|   |-- offline.js
|   |-- pattern.js
|   |-- planner-app.js
|   `-- weather.js
`-- storage/
    `-- cache/
        `-- weather/
```

Notes:
- Runtime weather cache files are present under `storage/cache/weather/`.
- Current checked-in background filename is `images/background/Backdrop.png`.
- Placeholder library files are not currently represented by tracked file entries in this snapshot.

---

## Routing Model

### Public
- `login.php`
- `register.php`
- `logout.php`

### Authenticated
- `index.php` (redirects to planner)
- `dashboard.php`
- `pattern_lab.php`
- `sar_cases.php`
- `settings.php`

### API
- `api/weather.php`
- `api/pattern.php`
- `api/mission.php`
- `api/export.php`
- `api/preferences.php`

### Base-path aware links
All internal routes/assets use `appUrl()` / `appBasePath()` from `includes/auth.php`, so the app works under a subfolder (e.g. `/Marine Guard/`).

---

## Auth, Session, Roles

Defined in `includes/auth.php` and `includes/user_management.php`.

Roles supported:
- `admin`
- `planner`
- `operator`
- `analyst`
- `viewer`
- `user`

Planner access:
- Allowed: `admin`, `planner`, `operator`, `analyst`, `user`
- Blocked: `viewer`

Session behavior:
- Session starts in auth include.
- Login regenerates session ID and rotates CSRF token.
- Session stores reduced auth payload (`id`, `username`, `role`, `force_password_change`).

Forced password change:
- `requireAuth(false)` redirects to `settings.php?password=required` when needed.

CSRF:
- Enforced on form routes (`login`, `register`, `settings`).
- API routes rely on authenticated session checks.

---

## UI Shell And Clocks

Shared layout:
- `includes/header.php`
- `includes/footer.php`

Header contains:
- Stylesheet cache-busting query strings using file modification time for `/css/style.css` (and local extra stylesheets) to reduce stale CSS caching.
- Branding
- Nav (non-minimal pages)
- User/access meta
- Two live clocks:
  - UTC (`#utc-clock`)
  - Jamaica local (`#jm-clock`, `America/Jamaica`)

Footer script:
- Updates clocks every second.
- Re-syncs on `pageshow` and `visibilitychange`.

---

## Theme System

Implemented in:
- `includes/theme.php`
- `settings.php`
- `includes/header.php`
- `css/style.css`

Capabilities:
- Global app background image path in `css/style.css` points to `../images/background/Backdrop.png`.
- Presets: `storm`, `sea_night`, `sandbar`
- Custom color scheme per user
- Stored in `user_preferences.preferences_json` under `theme`
- Applied globally via CSS variables injected by header

---

## Planner State And Behavior (`js/planner-app.js`)

Core map layers/markers:
- Last Known marker (datum lat/lng) on dedicated pane (`lastKnownPane`)
- Predicted search area center marker on `predictedPane`
- Predicted search area circle (uncertainty radius)
- Drift direction vector polyline from datum to predicted center
- Drift ensemble particle cloud (Monte Carlo style)
- Probability ellipse overlays (~50% and ~90%)
- Pattern layer on `patternPane`

Map panes (z-order):
- `patternPane` (lower)
- `ensemblePane` (between pattern and predicted)
- `predictedPane` (middle)
- `lastKnownPane` (top)

Datum behavior:
- Datum marker is always tied to entered datum coordinates.
- Marker popup shows exact datum lat/lng.

Drift/prediction behavior:
- Uses live weather vectors (wind+current) + object leeway.
- Uses datum time vs now to compute projection horizon.
- Adds sea-state multiplier to drift speed.
- Creates predicted center + search area circle + drift vector.
- Runs an ensemble drift simulation and renders particle spread + probability ellipses.

Legend keys now include:
- Last Known Location
- Predicted Search Area (Weather Drift)
- Drift Direction Vector
- Vessel Pattern
- Aircraft Pattern
- Probability Ellipse / Ensemble
- Depth / Contour Overlay

Legend adapts by asset type:
- Vessel key hidden for aircraft-only assets.
- Aircraft key hidden for vessel-only assets.
- Both shown for mixed assets.

Search pattern selector:
- Uses full names with code in UI (e.g. `Sector Search (SS)`).

Pattern status text:
- Uses full pattern name plus rendered code.

---

## Pattern Generation API (`api/pattern.php`)

Current behavior:
- Uses `mission.pattern_center_lat/lng` when provided to center generated search geometry; falls back to datum lat/lng when absent.
- Generates pattern-specific geometry for each code:
  - `SS`, `VS`, `TS`, `PS`, `OS`, `AS`, `CSC`
- Mixed asset mode still generates split vessel/aircraft tracks.
- Adds a minimum waypoint offset away from datum so pattern points do not collapse on last known location.

Response includes:
- `type`
- total distance/time
- `pod_percent`
- waypoint list with bearings/distances/elapsed

---

## Weather API (`api/weather.php`)

Current implemented behavior:
- Session-authenticated JSON endpoint.
- Uses real upstream providers at request time:
  - Open-Meteo Forecast (`api.open-meteo.com`)
  - Open-Meteo Marine (`marine-api.open-meteo.com`)
  - Sunrise-Sunset (`api.sunrise-sunset.org`)
- 300-second cache by rounded lat/lng key.
- `force=1` bypasses cache reads.
- Adds source metadata with per-source status and freshness.
- Applies critical-data gate: wind/current/wave/daylight must be present.
- If live fetch is insufficient and a stale cache file exists, returns stale cached payload with warning.
- If live fetch is insufficient and no cache exists, returns HTTP 503 with source errors.

Response includes wind/current/wave/daylight, derived sea state, visibility, freshness flags, and `source_meta`.

---

## Mission Save / Export / Preferences

- `api/mission.php`: creates or updates mission + assets + waypoints.
- `api/export.php`: exports JSON, CSV, GeoJSON, KML, GPX, basic PDF stream.
- `api/preferences.php`: persists planner preferences by user.

---

## Database

- Connection defaults in `config/db.php` (`sar_app`, root, blank password unless env overrides).
- Runtime schema helpers ensure required columns/tables:
  - `ensureMissionPlanningSchema()`
  - `ensurePreferencesSchema()`
  - `ensureUserManagementSchema()`

---

## Settings Page

- User password change form
- Theme customization form
- Admin user create/manage forms

---

## Known Current Gaps

- Ensemble drift and probability ellipses are browser-side heuristic outputs and are not yet calibrated/validated against local drifter ground truth or full SAROPS-grade data assimilation.
- Export PDF remains a lightweight placeholder PDF stream.
- Some static assets may remain environment-specific/non-final in local setups.

---

## Snapshot Integrity

This AGENTS.md reflects the workspace state at update time and should be treated as the baseline for subsequent implementation steps.

