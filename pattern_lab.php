<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireAuth();
if (!canAccessPlanner()) {
    http_response_code(403);
    exit('Planner access is not available for this role.');
}

$pageTitle = 'Pattern Lab';
$extraStyles = ['/css/planner.css'];
require __DIR__ . '/includes/header.php';
?>
<section class="planner-wrap">
    <header class="card planner-hero">
        <h2>Live SAR Pattern Generator</h2>
        <p>Enter datum, update live conditions, project drift, and generate search patterns.</p>
        <p><a href="<?= htmlspecialchars(appUrl('/sar_cases.php')) ?>">SAR Cases</a> | <a href="<?= htmlspecialchars(appUrl('/settings.php')) ?>">Settings</a></p>
    </header>

    <section class="grid cards-4" id="top-status">
        <article class="card"><h3>Projected Target</h3><p id="projected-target-status">Awaiting weather feed</p></article>
        <article class="card"><h3>Weather Confidence</h3><p id="weather-confidence">--</p></article>
        <article class="card"><h3>Pattern Status</h3><p id="pattern-status">Not generated</p></article>
        <article class="card"><h3>Saved Case</h3><p id="saved-case-status">Unsaved</p></article>
    </section>

    <section class="grid planner-grid">
        <article class="card">
            <h3>Mission Input</h3>
            <label>Mission name <input id="mission_name" value="Mission"></label>
            <label>Search pattern
                <select id="search_pattern">
                    <option value="SS">Sector Search (VS)</option>
                    
                    <option value="TS">Trackline Search (TS)</option>
                    <option value="PS">Parallel Sweep Search (PS)</option>
                    <option value="OS">Expanding Square Search (SS)</option>
                    
                    <option value="CSC">Combined Search Coordination (CSC)</option>
                </select>
            </label>
            <label>Datum latitude <input id="datum_lat" type="number" step="0.000001" value="18.109600"></label>
            <label>Datum longitude <input id="datum_lng" type="number" step="0.000001" value="-77.297500"></label>
            <label>Datum time <input id="datum_time" type="datetime-local"></label>
            <label>Uncertainty radius (NM) <input id="uncertainty_radius_nm" type="number" min="0" step="0.1" value="0.5"></label>
        </article>

        <article class="card">
            <h3>Environment</h3>
            <p><button id="refresh-weather-btn" type="button">Refresh now</button></p>
            <label><input id="auto_refresh_weather" type="checkbox" checked> Auto-refresh weather</label>
            <label><input id="auto_generate_pattern" type="checkbox" checked> Auto-generate pattern</label>
            <p id="weather-gate" class="weather-gate weather-gate-pending">Waiting for live weather...</p>
            <p>Wind: <strong id="wind-metric">--</strong></p>
            <p>Current: <strong id="current-metric">--</strong></p>
            <p>Drift: <strong id="drift-metric">--</strong></p>
            <p>Wave/Sea: <strong id="wave-metric">--</strong></p>
        </article>

        <article class="card">
            <h3>Search Setup</h3>
            <label>Asset type
                <select id="asset_type">
                    <option value="coast_guard_vessel">Coast Guard Vessel</option>
                    <option value="rib">Rib</option>
                    <option value="helicopter">Helicopter</option>
                    <option value="fixed_wing">Fixed Wing</option>
                    <option value="mixed">Mixed</option>
                </select>
            </label>
            <label>Search object
                <select id="object_type">
                    <option>Man overboard</option><option>Life raft (no sail)</option><option>Life raft (with sail)</option><option>Small vessel</option><option>Disabled vessel</option><option>Skiff / RIB</option><option>Aircraft debris</option>
                </select>
            </label>
            <label class="generic-field">Speed kts <input id="speed_kts" type="number" value="12" step="0.1"></label>
            <label class="generic-field">Endurance hrs <input id="endurance_hrs" type="number" value="6" step="0.1"></label>
            <label id="altitude-wrap">Altitude ft <input id="altitude_ft" type="number" value="500"></label>
            <label id="min-depth-wrap">Minimum safe depth m <input id="min_safe_depth_m" type="number" value="10"></label>

            <div id="mixed-fields" hidden>
                <label>vessel_speed_kts <input id="vessel_speed_kts" type="number" step="0.1" value="10"></label>
                <label>vessel_endurance_hrs <input id="vessel_endurance_hrs" type="number" step="0.1" value="8"></label>
                <label>vessel_min_safe_depth_m <input id="vessel_min_safe_depth_m" type="number" step="1" value="10"></label>
                <label>aircraft_speed_kts <input id="aircraft_speed_kts" type="number" step="0.1" value="110"></label>
                <label>aircraft_endurance_hrs <input id="aircraft_endurance_hrs" type="number" step="0.1" value="3"></label>
                <label>aircraft_altitude_ft <input id="aircraft_altitude_ft" type="number" step="100" value="1200"></label>
            </div>
        </article>

        <article class="card">
            <h3>Actions</h3>
            <p><button id="generate-pattern-btn" type="button">Generate Pattern</button></p>
            <p><button id="save-mission-btn" type="button" disabled>Save Mission</button></p>
            <p class="export-row">
                <button class="export-btn" data-format="json" disabled>JSON</button>
                <button class="export-btn" data-format="geojson" disabled>GeoJSON</button>
                <button class="export-btn" data-format="kml" disabled>KML</button>
                <button class="export-btn" data-format="gpx" disabled>GPX</button>
                <button class="export-btn" data-format="csv" disabled>CSV</button>
                <button class="export-btn" data-format="pdf" disabled>PDF</button>
            </p>
            <p id="map-status-chip">Map ready</p>
        </article>
    </section>

    <article class="card">
        <div class="map-toolbar">
            <button id="view-overview" type="button">Overview</button>
            <button id="view-map" type="button">Full Map</button>
            <label>Depth mode
                <select id="depth_mode">
                    <option value="off">off</option>
                    <option value="openseamap">openseamap</option>
                    <option value="local">local</option>
                    <option value="both" selected>both</option>
                </select>
            </label>
        </div>
        <div id="map" style="height: 460px;"></div>
                <div class="map-key" id="map-key">
            <span class="key-item"><span class="key-dot key-last"></span> Last Known Location</span>
            <span class="key-item"><span class="key-dot key-current"></span> Predicted Search Area (Weather Drift)</span>
            <span class="key-item"><span class="key-line key-drift"></span> Drift Direction Vector</span>
            <span class="key-item"><span class="key-line key-probability"></span> Probability Ellipse / Ensemble</span>
            <span class="key-item"><span class="key-dot key-vessel"></span> Vessel Pattern</span>
            <span class="key-item"><span class="key-dot key-aircraft"></span> Aircraft Pattern</span>
            <span class="key-item"><span class="key-dot key-depth"></span> Depth / Contour Overlay</span>
        </div>
    </article>

    <article class="card">
        <h3>Summary</h3>
        <p>Projected datum: <span id="summary-datum">--</span></p>
        <p>Drift direction: <span id="summary-drift-direction">--</span></p>
        <p>Probability spread: <span id="summary-probability">--</span></p>
        <p>Total distance: <span id="summary-distance">--</span></p>
        <p>Total time: <span id="summary-time">--</span></p>
        <p>POD: <span id="summary-pod">--</span></p>
        <p>Operational notes: <span id="summary-notes">--</span></p>
        <p>Environment feed summary: <span id="summary-env">--</span></p>
    </article>

    <article class="card">
        <h3>Waypoints</h3>
        <table id="waypoint-table">
            <thead><tr><th>#</th><th>Label</th><th>Bearing</th><th>Distance</th><th>Elapsed</th><th>Coordinates</th></tr></thead>
            <tbody></tbody>
        </table>
    </article>
</section>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/shpjs@latest/dist/shp.min.js"></script>
<script src="<?= htmlspecialchars(appUrl('/js/planner-app.js')) ?>"></script>
<?php require __DIR__ . '/includes/footer.php';






