const state = {
  map: null,
  datumMarker: null,
  projectedMarker: null,
  driftVectorLine: null,
  projectedAreaCircle: null,
  ensembleLayer: null,
  probabilityEllipse50: null,
  probabilityEllipse90: null,
  uncertaintyCircle: null,
  patternLayer: null,
  depthTileLayer: null,
  localContourLayer: null,
  localContourLabelLayer: null,
  localContoursLoaded: false,
  localContourFeatures: null,
  latestWeather: null,
  latestPattern: null,
  weatherReady: false,
  weatherGateMessage: 'Waiting for live weather...',
  lastSavedMissionId: null,
  weatherTimer: null,
  datumRefreshTimer: null,
  preferencesTimer: null,
  mapView: 'overview',
};


const searchPatternNames = {
  SS: 'Sector Search',
  VS: 'Visual Search',
  TS: 'Trackline Search',
  PS: 'Parallel Sweep Search',
  OS: 'Expanding Square Search',
  AS: 'Creeping Line Search',
  CSC: 'Combined Search Coordination',
};

function searchPatternLabel(code) {
  const key = String(code || '').toUpperCase();
  return searchPatternNames[key] || 'Search Pattern';
}

function cardinalFromDegrees(deg) {
  const dirs = ['N','NNE','NE','ENE','E','ESE','SE','SSE','S','SSW','SW','WSW','W','WNW','NW','NNW'];
  const d = ((Number(deg) % 360) + 360) % 360;
  return dirs[Math.round(d / 22.5) % 16];
}
const leewayFactors = {
  'Man overboard': 0.018,
  'Life raft (no sail)': 0.028,
  'Life raft (with sail)': 0.05,
  'Small vessel': 0.035,
  'Disabled vessel': 0.03,
  'Skiff / RIB': 0.032,
  'Aircraft debris': 0.012,
};

const els = {};

const APP_BASE = document.documentElement.dataset.appBase || '';
function appPath(path) {
  return `${APP_BASE}${path.startsWith('/') ? path : '/' + path}`;
}

document.addEventListener('DOMContentLoaded', init);

function init() {
  bindEls();
  applyWeatherGateState(false, state.weatherGateMessage, 'pending');
  initMap();
  if (!els.datumTime.value) {
    els.datumTime.value = new Date().toISOString().slice(0, 16);
  }
  bindEvents();
  loadPreferences().finally(() => {
    syncMapView();
    syncAssetFieldVisibility();
    syncDatumToMap();
    fetchWeather();
  });
}

function bindEls() {
  const idMap = {
    missionName: 'mission_name', searchPattern: 'search_pattern', datumLat: 'datum_lat', datumLng: 'datum_lng', datumTime: 'datum_time',
    uncertainty: 'uncertainty_radius_nm', refreshWeatherBtn: 'refresh-weather-btn', autoRefresh: 'auto_refresh_weather', autoGenerate: 'auto_generate_pattern',
    assetType: 'asset_type', objectType: 'object_type', speed: 'speed_kts', endurance: 'endurance_hrs', altitude: 'altitude_ft', minDepth: 'min_safe_depth_m',
    vesselSpeed: 'vessel_speed_kts', vesselEndurance: 'vessel_endurance_hrs', vesselMinDepth: 'vessel_min_safe_depth_m', aircraftSpeed: 'aircraft_speed_kts',
    aircraftEndurance: 'aircraft_endurance_hrs', aircraftAltitude: 'aircraft_altitude_ft', mixedFields: 'mixed-fields', mapStatus: 'map-status-chip',
    generateBtn: 'generate-pattern-btn', saveBtn: 'save-mission-btn', depthMode: 'depth_mode', windMetric: 'wind-metric', currentMetric: 'current-metric',
    driftMetric: 'drift-metric', waveMetric: 'wave-metric', weatherConfidence: 'weather-confidence', patternStatus: 'pattern-status', savedCase: 'saved-case-status',
    weatherGate: 'weather-gate',
    projectedStatus: 'projected-target-status', summaryDatum: 'summary-datum', summaryDistance: 'summary-distance', summaryTime: 'summary-time',
    summaryPod: 'summary-pod', summaryNotes: 'summary-notes', summaryEnv: 'summary-env', summaryDriftDirection: 'summary-drift-direction', summaryProbability: 'summary-probability', waypointTableBody: 'waypoint-table',
    viewOverview: 'view-overview', viewMap: 'view-map',
  };
  Object.entries(idMap).forEach(([k, v]) => (els[k] = document.getElementById(v)));
}

function initMap() {
  state.map = L.map('map').setView([18.1096, -77.2975], 8);
  state.map.createPane('patternPane');
  state.map.getPane('patternPane').style.zIndex = '410';
  state.map.createPane('predictedPane');
  state.map.getPane('predictedPane').style.zIndex = '430';
  state.map.createPane('ensemblePane');
  state.map.getPane('ensemblePane').style.zIndex = '420';
  state.map.createPane('lastKnownPane');
  state.map.getPane('lastKnownPane').style.zIndex = '460';
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 18,
    attribution: '&copy; OpenStreetMap contributors',
  }).addTo(state.map);

  L.tileLayer('https://tiles.openseamap.org/seamark/{z}/{x}/{y}.png', { opacity: 0.55 }).addTo(state.map);

  state.depthTileLayer = L.tileLayer.wms('https://wms.gebco.net/mapserv?', {
    layers: 'gebco_latest', format: 'image/png', transparent: true, opacity: 0.72,
  });

  state.localContourLayer = L.geoJSON([], {
    style: (f) => {
      const c = Math.abs(Number((f.properties || {}).CONTOUR || 0));
      const shade = Math.max(25, 180 - Math.floor(c / 25));
      return { color: `rgb(0, ${Math.min(180, shade)}, ${Math.min(255, shade + 40)})`, weight: c > 2000 ? 2.5 : 1.4, opacity: 0.9 };
    },
  });

  state.localContourLabelLayer = L.layerGroup();

  state.map.on('click', (e) => {
    els.datumLat.value = e.latlng.lat.toFixed(6);
    els.datumLng.value = e.latlng.lng.toFixed(6);
    syncDatumToMap();
    triggerDatumWeatherRefresh();
    queuePreferencesSave();
  });

  state.map.on('zoomend moveend', () => {
    if (state.localContoursLoaded) renderLocalContourLabels();
  });
}

function bindEvents() {
  ['datumLat', 'datumLng', 'datumTime', 'uncertainty'].forEach((k) => {
    els[k].addEventListener('input', () => {
      syncDatumToMap();
      triggerDatumWeatherRefresh();
      queuePreferencesSave();
    });
  });

  els.refreshWeatherBtn.addEventListener('click', () => fetchWeather(true));
  els.autoRefresh.addEventListener('change', queuePreferencesSave);
  els.autoGenerate.addEventListener('change', queuePreferencesSave);
  els.generateBtn.addEventListener('click', generatePattern);
  els.saveBtn.addEventListener('click', saveMission);

  document.querySelectorAll('.export-btn').forEach((btn) => {
    btn.addEventListener('click', () => exportMission(btn.dataset.format));
  });

  [
    'missionName','searchPattern','assetType','objectType','speed','endurance','altitude','minDepth','vesselSpeed','vesselEndurance',
    'vesselMinDepth','aircraftSpeed','aircraftEndurance','aircraftAltitude','depthMode',
  ].forEach((k) => {
    els[k].addEventListener('change', () => {
      if (k === 'assetType' || k === 'searchPattern') syncAssetFieldVisibility();
      if (k === 'depthMode') syncDepthChart();
      queuePreferencesSave();
    });
  });

  els.viewOverview.addEventListener('click', () => {
    state.mapView = 'overview';
    syncMapView();
    queuePreferencesSave();
  });

  els.viewMap.addEventListener('click', () => {
    state.mapView = 'map';
    syncMapView();
    queuePreferencesSave();
  });
}

function syncMapView() {
  document.body.classList.toggle('map-focus', state.mapView === 'map');
  setTimeout(() => state.map.invalidateSize(), 200);
}

function syncAssetFieldVisibility() {
  const a = els.assetType.value;
  const mixed = a === 'mixed';
  els.mixedFields.hidden = !mixed;
  document.querySelectorAll('.generic-field').forEach((el) => (el.style.display = mixed ? 'none' : 'block'));
  document.getElementById('altitude-wrap').style.display = mixed || a.includes('wing') || a === 'helicopter' ? 'block' : 'none';
  document.getElementById('min-depth-wrap').style.display = mixed || a === 'coast_guard_vessel' || a === 'rib' ? 'block' : 'none';

  if (mixed && els.searchPattern.value !== 'CSC') {
    els.searchPattern.value = 'CSC';
    els.patternStatus.textContent = `${searchPatternLabel('CSC')} (CSC) enforced for mixed vessel/aircraft tracks.`;
  }

  syncMapKeyByAssetType(a);
}

function syncMapKeyByAssetType(assetType) {
  const vesselTypes = ['coast_guard_vessel', 'rib'];
  const aircraftTypes = ['helicopter', 'fixed_wing'];

  const showVessel = assetType === 'mixed' || vesselTypes.includes(assetType);
  const showAircraft = assetType === 'mixed' || aircraftTypes.includes(assetType);

  toggleKeyVisibility('key-vessel', showVessel);
  toggleKeyVisibility('key-aircraft', showAircraft);
  toggleKeyVisibility('key-last', true);
  toggleKeyVisibility('key-current', true);
  toggleKeyVisibility('key-depth', true);
  toggleKeyVisibility('key-drift', true);
  toggleKeyVisibility('key-probability', true);
}

function toggleKeyVisibility(keyClass, visible) {
  document.querySelectorAll('.key-item').forEach((item) => {
    if (item.querySelector('.' + keyClass)) {
      item.classList.toggle('key-hidden', !visible);
    }
  });
}
function syncDatumToMap() {
  const lat = Number(els.datumLat.value);
  const lng = Number(els.datumLng.value);
  const nm = Math.max(0.1, Number(els.uncertainty.value || 0.5));
  const m = nm * 1852;

  if (!state.datumMarker) {
    state.datumMarker = L.circleMarker([lat, lng], { pane: 'lastKnownPane', radius: 10, color: '#4ea8ff', fillColor: '#4ea8ff', fillOpacity: 1, weight: 3 }).addTo(state.map).bindPopup('Last Known Location');
    state.datumMarker.bindTooltip('LKP', { permanent: true, direction: 'top', offset: [0, -10], className: 'lkp-label' });
  }
  state.datumMarker.setLatLng([lat, lng]);
  state.datumMarker.bindPopup(`Last Known Location<br>${lat.toFixed(5)}, ${lng.toFixed(5)}`);

  if (!state.uncertaintyCircle) {
    state.uncertaintyCircle = L.circle([lat, lng], { pane: 'predictedPane', radius: m, color: '#086f8a', weight: 1.5, fillOpacity: 0.1 }).addTo(state.map);
  }
  state.uncertaintyCircle.setLatLng([lat, lng]).setRadius(m);
  if (state.datumMarker && state.datumMarker.bringToFront) state.datumMarker.bringToFront();

  if (state.map.getZoom() < 8) {
    state.map.setView([lat, lng], 8);
  } else {
    state.map.panTo([lat, lng]);
  }
}

function triggerDatumWeatherRefresh() {
  clearTimeout(state.datumRefreshTimer);
  applyWeatherGateState(false, 'Refreshing live weather for updated datum...', 'pending');
  state.datumRefreshTimer = setTimeout(() => fetchWeather(), 350);
}

async function fetchWeather(force = false) {
  const lat = Number(els.datumLat.value);
  const lng = Number(els.datumLng.value);
  try {
    const res = await fetch(`${appPath('/api/weather.php')}?lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}${force ? '&force=1' : ''}`);
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || 'Weather fetch failed');
    state.latestWeather = data;
    const readiness = assessWeatherReadiness(data);
    const gateTone = readiness.ready ? 'ok' : 'warn';
    applyWeatherGateState(readiness.ready, readiness.message, gateTone);
    updateWeatherSummary(data);
    recomputeProjectedTarget();
    scheduleWeatherRefresh();
    if (els.autoGenerate.checked && readiness.ready) {
      generatePattern();
    }
  } catch (err) {
    els.mapStatus.textContent = `Weather error: ${err.message}`;
  }
}

function scheduleWeatherRefresh() {
  clearTimeout(state.weatherTimer);
  if (!els.autoRefresh.checked) return;
  state.weatherTimer = setTimeout(() => fetchWeather(), 5 * 60 * 1000);
}

function updateWeatherSummary(data) {
  const wind = data.wind || {};
  const current = data.current || {};
  const wave = data.wave || {};

  els.windMetric.textContent = `${num(wind.speed_kts)} kts @ ${num(wind.dir_deg)} deg`;
  els.currentMetric.textContent = `${num(current.speed_kts)} kts @ ${num(current.dir_deg)} deg`;
  els.waveMetric.textContent = `${num(wave.height_m)} m / SS ${data.sea_state ?? '--'}`;
  els.weatherConfidence.textContent = `${Math.round(((wind.confidence || 0) * 100))}%`;
  els.summaryEnv.textContent = `Wind ${num(wind.speed_kts)} kts, current ${num(current.speed_kts)} kts, wave ${num(wave.height_m)} m`;
}

function recomputeProjectedTarget() {
  if (!state.latestWeather) return;

  const datumLat = Number(els.datumLat.value);
  const datumLng = Number(els.datumLng.value);
  if (!Number.isFinite(datumLat) || !Number.isFinite(datumLng)) return;

  const leeway = leewayFactors[els.objectType.value] || 0.02;
  const wind = state.latestWeather.wind || {};
  const current = state.latestWeather.current || {};
  const seaState = Number(state.latestWeather.sea_state || 0);

  const windSpeed = Number(wind.speed_kts || 0) * leeway;
  const windDir = (Number(wind.dir_deg || 0) + 180) % 360;
  const currentSpeed = Number(current.speed_kts || 0);
  const currentDir = Number(current.dir_deg || 0);

  const vecRaw = addVectors(windSpeed, windDir, currentSpeed, currentDir);

  // Adjust drift speed using sea-state intensity from live weather.
  const seaStateMultiplier = Math.max(0.85, Math.min(1.35, 1 + ((seaState - 3) * 0.04)));
  const adjustedDriftSpeed = vecRaw.speed * seaStateMultiplier;
  const driftCardinal = cardinalFromDegrees(vecRaw.dir);

  els.driftMetric.textContent = `${num(adjustedDriftSpeed)} kts @ ${num(vecRaw.dir)} deg (${driftCardinal})`;

  const datumTime = new Date(els.datumTime.value);
  const elapsedHours = Math.max(0, (Date.now() - datumTime.getTime()) / 3600000);
  // Ensure a visible forward search prediction even when datum time is near "now".
  const forecastHours = Math.max(elapsedHours, 0.5);
  const distanceNm = adjustedDriftSpeed * forecastHours;

  const projected = destinationPoint(datumLat, datumLng, vecRaw.dir, distanceNm);

  if (!state.projectedMarker) {
    state.projectedMarker = L.circleMarker([projected.lat, projected.lng], {
      pane: 'predictedPane',
      radius: 7,
      color: '#ffc25d',
      fillColor: '#ffc25d',
      fillOpacity: 0.95,
      weight: 2,
    }).addTo(state.map).bindPopup('Predicted Search Area Center');
  }
  state.projectedMarker.setLatLng([projected.lat, projected.lng]);
  state.projectedMarker.bindPopup(
    `Predicted Search Area Center<br>${projected.lat.toFixed(5)}, ${projected.lng.toFixed(5)}<br>` +
    `Drift ${num(vecRaw.dir)} deg (${driftCardinal}), forecast ${num(forecastHours, 2)} h`
  );

  const searchAreaRadiusNm = Math.max(0.2, Number(els.uncertainty.value || 0.5));
  const searchAreaRadiusM = searchAreaRadiusNm * 1852;
  if (!state.projectedAreaCircle) {
    state.projectedAreaCircle = L.circle([projected.lat, projected.lng], {
      pane: 'predictedPane',
      radius: searchAreaRadiusM,
      color: '#ffc25d',
      weight: 1.5,
      dashArray: '6 4',
      fillColor: '#ffc25d',
      fillOpacity: 0.12,
    }).addTo(state.map);
  }
  state.projectedAreaCircle.setLatLng([projected.lat, projected.lng]).setRadius(searchAreaRadiusM);

  if (!state.driftVectorLine) {
    state.driftVectorLine = L.polyline([[datumLat, datumLng], [projected.lat, projected.lng]], {
      pane: 'predictedPane',
      color: '#ffd166',
      weight: 2,
      dashArray: '7 5',
      opacity: 0.9,
    }).addTo(state.map);
  }
  state.driftVectorLine.setLatLngs([[datumLat, datumLng], [projected.lat, projected.lng]]);

  const ensemble = simulateDriftEnsemble({
    originLat: datumLat,
    originLng: datumLng,
    baseSpeedKts: adjustedDriftSpeed,
    baseDirDeg: vecRaw.dir,
    forecastHours,
    uncertaintyNm: searchAreaRadiusNm,
    seaState,
    sampleCount: 84,
  });
  renderDriftProbability(ensemble);

  els.projectedStatus.textContent = `Predicted search area center: ${projected.lat.toFixed(5)}, ${projected.lng.toFixed(5)} (r=${num(searchAreaRadiusNm, 2)} NM)`;
  els.summaryDatum.textContent = `${projected.lat.toFixed(5)}, ${projected.lng.toFixed(5)} at ${new Date().toISOString()}`;
  if (els.summaryDriftDirection) {
    els.summaryDriftDirection.textContent = `${num(vecRaw.dir)} deg (${driftCardinal}), sea-state factor ${num(seaStateMultiplier, 2)}x`;
  }
  if (els.summaryProbability) {
    els.summaryProbability.textContent = `CE50 ~${num(ensemble.ce50_nm, 2)} NM, CE90 ~${num(ensemble.ce90_nm, 2)} NM`;
  }

  state.latestDrift = {
    speed_kts: adjustedDriftSpeed,
    dir_deg: vecRaw.dir,
    wind_speed_kts: Number(wind.speed_kts || 0),
    wind_dir_deg: Number(wind.dir_deg || 0),
    current_speed_kts: Number(current.speed_kts || 0),
    current_dir_deg: Number(current.dir_deg || 0),
    sea_state: seaState,
    sea_state_factor: seaStateMultiplier,
    forecast_hours: forecastHours,
    projected_center_lat: projected.lat,
    projected_center_lng: projected.lng,
  };
}
function addVectors(speedA, dirA, speedB, dirB) {
  const a = toXY(speedA, dirA);
  const b = toXY(speedB, dirB);
  const x = a.x + b.x;
  const y = a.y + b.y;
  const speed = Math.sqrt(x * x + y * y);
  let dir = Math.atan2(x, y) * 180 / Math.PI;
  if (dir < 0) dir += 360;
  return { speed, dir };
}

function toXY(speed, dirDeg) {
  const r = dirDeg * Math.PI / 180;
  return { x: speed * Math.sin(r), y: speed * Math.cos(r) };
}

function destinationPoint(lat, lng, bearingDeg, distanceNm) {
  const R = 6371000;
  const brng = bearingDeg * Math.PI / 180;
  const d = distanceNm * 1852;
  const p1 = lat * Math.PI / 180;
  const l1 = lng * Math.PI / 180;
  const p2 = Math.asin(Math.sin(p1) * Math.cos(d / R) + Math.cos(p1) * Math.sin(d / R) * Math.cos(brng));
  const l2 = l1 + Math.atan2(Math.sin(brng) * Math.sin(d / R) * Math.cos(p1), Math.cos(d / R) - Math.sin(p1) * Math.sin(p2));
  return { lat: p2 * 180 / Math.PI, lng: l2 * 180 / Math.PI };
}


function simulateDriftEnsemble(opts) {
  const count = Math.max(24, Number(opts.sampleCount || 72));
  const samples = [];
  const baseDist = Math.max(0, Number(opts.baseSpeedKts || 0) * Number(opts.forecastHours || 0));
  const seaScale = Math.max(0.7, Math.min(1.5, 1 + ((Number(opts.seaState || 3) - 3) * 0.06)));
  const dirSigma = 10 + (seaScale * 6);
  const speedSigma = 0.18 + ((seaScale - 1) * 0.08);
  const minExtra = Math.max(0.08, Number(opts.uncertaintyNm || 0.5) * 0.16);

  for (let i = 0; i < count; i += 1) {
    const speedFactor = clamp(1 + (randn() * speedSigma), 0.45, 1.95);
    const dirOffset = randn() * dirSigma;
    const jitter = randn() * (Number(opts.uncertaintyNm || 0.5) * 0.22);
    const distNm = Math.max(0.02, (baseDist * speedFactor) + minExtra + jitter);
    const point = destinationPoint(
      Number(opts.originLat),
      Number(opts.originLng),
      Number(opts.baseDirDeg) + dirOffset,
      distNm
    );
    samples.push(point);
  }

  return summarizeEnsemble(samples);
}

function summarizeEnsemble(samples) {
  if (!samples.length) {
    return { samples: [], center: null, ce50_nm: 0, ce90_nm: 0, angle_deg: 0, major90_nm: 0, minor90_nm: 0, major50_nm: 0, minor50_nm: 0 };
  }
  const center = {
    lat: samples.reduce((a, p) => a + p.lat, 0) / samples.length,
    lng: samples.reduce((a, p) => a + p.lng, 0) / samples.length,
  };

  const xy = samples.map((p) => latLngToLocalNm(center.lat, center.lng, p.lat, p.lng));
  const radii = xy.map((p) => Math.hypot(p.east, p.north)).sort((a, b) => a - b);
  const ce50 = quantileSorted(radii, 0.50);
  const ce90 = quantileSorted(radii, 0.90);

  const stats = covariance2D(xy);
  const eig = eigen2x2(stats.varE, stats.varN, stats.covEN);
  const majorSigma = Math.sqrt(Math.max(0.0001, eig.lambda1));
  const minorSigma = Math.sqrt(Math.max(0.0001, eig.lambda2));
  const k50 = 1.18;
  const k90 = 2.146;

  return {
    samples,
    center,
    ce50_nm: ce50,
    ce90_nm: ce90,
    angle_deg: eig.angleDeg,
    major50_nm: majorSigma * k50,
    minor50_nm: minorSigma * k50,
    major90_nm: majorSigma * k90,
    minor90_nm: minorSigma * k90,
  };
}

function renderDriftProbability(ensemble) {
  if (!ensemble || !ensemble.center) return;

  if (!state.ensembleLayer) {
    state.ensembleLayer = L.layerGroup().addTo(state.map);
  }
  state.ensembleLayer.clearLayers();
  ensemble.samples.forEach((p) => {
    state.ensembleLayer.addLayer(L.circleMarker([p.lat, p.lng], {
      pane: 'ensemblePane',
      radius: 2,
      color: '#ffd166',
      fillColor: '#ffd166',
      fillOpacity: 0.22,
      opacity: 0.28,
      weight: 1,
      interactive: false,
    }));
  });

  const poly50 = buildEllipsePoints(ensemble.center.lat, ensemble.center.lng, ensemble.major50_nm, ensemble.minor50_nm, ensemble.angle_deg, 48);
  const poly90 = buildEllipsePoints(ensemble.center.lat, ensemble.center.lng, ensemble.major90_nm, ensemble.minor90_nm, ensemble.angle_deg, 64);

  if (!state.probabilityEllipse50) {
    state.probabilityEllipse50 = L.polygon(poly50, {
      pane: 'ensemblePane',
      color: '#ffbf5e',
      weight: 1.2,
      fillColor: '#ffbf5e',
      fillOpacity: 0.12,
      opacity: 0.8,
      interactive: false,
    }).addTo(state.map);
  } else {
    state.probabilityEllipse50.setLatLngs(poly50);
  }

  if (!state.probabilityEllipse90) {
    state.probabilityEllipse90 = L.polygon(poly90, {
      pane: 'ensemblePane',
      color: '#ff9f43',
      dashArray: '6 5',
      weight: 1.4,
      fillColor: '#ff9f43',
      fillOpacity: 0.07,
      opacity: 0.8,
      interactive: false,
    }).addTo(state.map);
  } else {
    state.probabilityEllipse90.setLatLngs(poly90);
  }
}

function buildEllipsePoints(centerLat, centerLng, majorNm, minorNm, angleDeg, segments = 48) {
  const points = [];
  const theta = angleDeg * Math.PI / 180;
  for (let i = 0; i <= segments; i += 1) {
    const t = (i / segments) * (Math.PI * 2);
    const x = majorNm * Math.cos(t);
    const y = minorNm * Math.sin(t);
    const east = (x * Math.cos(theta)) - (y * Math.sin(theta));
    const north = (x * Math.sin(theta)) + (y * Math.cos(theta));
    const bearing = (Math.atan2(east, north) * 180 / Math.PI + 360) % 360;
    const dist = Math.hypot(east, north);
    const p = destinationPoint(centerLat, centerLng, bearing, dist);
    points.push([p.lat, p.lng]);
  }
  return points;
}

function latLngToLocalNm(originLat, originLng, lat, lng) {
  const north = (lat - originLat) * 60;
  const east = (lng - originLng) * 60 * Math.cos(originLat * Math.PI / 180);
  return { east, north };
}

function covariance2D(points) {
  const n = Math.max(1, points.length);
  const meanE = points.reduce((a, p) => a + p.east, 0) / n;
  const meanN = points.reduce((a, p) => a + p.north, 0) / n;
  let varE = 0;
  let varN = 0;
  let covEN = 0;
  points.forEach((p) => {
    const de = p.east - meanE;
    const dn = p.north - meanN;
    varE += de * de;
    varN += dn * dn;
    covEN += de * dn;
  });
  const denom = Math.max(1, n - 1);
  return { varE: varE / denom, varN: varN / denom, covEN: covEN / denom };
}

function eigen2x2(varE, varN, covEN) {
  const trace = varE + varN;
  const det = (varE * varN) - (covEN * covEN);
  const delta = Math.sqrt(Math.max(0, (trace * trace) - (4 * det)));
  const lambda1 = Math.max(0.0001, (trace + delta) / 2);
  const lambda2 = Math.max(0.0001, (trace - delta) / 2);
  const vx = covEN;
  const vy = lambda1 - varE;
  const angleDeg = (Math.atan2(vx, vy) * 180 / Math.PI + 360) % 360;
  return { lambda1, lambda2, angleDeg };
}

function quantileSorted(arr, q) {
  if (!arr.length) return 0;
  const idx = (arr.length - 1) * q;
  const lo = Math.floor(idx);
  const hi = Math.ceil(idx);
  if (lo === hi) return arr[lo];
  const frac = idx - lo;
  return arr[lo] + ((arr[hi] - arr[lo]) * frac);
}

function randn() {
  let u = 0;
  let v = 0;
  while (u === 0) u = Math.random();
  while (v === 0) v = Math.random();
  return Math.sqrt(-2 * Math.log(u)) * Math.cos(2 * Math.PI * v);
}

function clamp(n, min, max) {
  return Math.min(max, Math.max(min, n));
}
function buildPatternPayload() {
  const drift = state.latestDrift || {};
  const mission = {
    mission_name: els.missionName.value,
    incident_type: 'SAR planning',
    object_type: els.objectType.value,
    datum_lat: Number(els.datumLat.value),
    datum_lng: Number(els.datumLng.value),
    pattern_center_lat: Number(drift.projected_center_lat ?? els.datumLat.value),
    pattern_center_lng: Number(drift.projected_center_lng ?? els.datumLng.value),
    datum_time: new Date(els.datumTime.value).toISOString(),
    visibility_nm: Number((state.latestWeather || {}).visibility_nm || 0),
    sea_state: Number((state.latestWeather || {}).sea_state || 0),
    day_night: 'auto',
    auto_day_night: true,
    uncertainty_radius_nm: Number(els.uncertainty.value || 0.5),
    drift_speed_kts: Number(drift.speed_kts || 0),
    drift_dir_deg: Number(drift.dir_deg || 0),
    wind_speed_kts: Number(drift.wind_speed_kts || 0),
    wind_dir_deg: Number(drift.wind_dir_deg || 0),
    current_speed_kts: Number(drift.current_speed_kts || 0),
    current_dir_deg: Number(drift.current_dir_deg || 0),
  };

  const asset = {
    asset_name: 'Primary asset',
    asset_type: els.assetType.value,
    search_pattern: els.searchPattern.value,
    speed_kts: Number(els.speed.value || 0),
    endurance_hrs: Number(els.endurance.value || 0),
    altitude_ft: Number(els.altitude.value || 0),
    min_safe_depth_m: Number(els.minDepth.value || 0),
  };

  if (asset.asset_type === 'mixed') {
    asset.search_pattern = 'CSC';
    asset.speed_kts = Number(els.vesselSpeed.value || 0);
    asset.endurance_hrs = Number(els.vesselEndurance.value || 0);
    asset.altitude_ft = Number(els.aircraftAltitude.value || 0);
    asset.min_safe_depth_m = Number(els.vesselMinDepth.value || 0);
    asset.vessel_speed_kts = Number(els.vesselSpeed.value || 0);
    asset.vessel_endurance_hrs = Number(els.vesselEndurance.value || 0);
    asset.vessel_min_safe_depth_m = Number(els.vesselMinDepth.value || 0);
    asset.aircraft_speed_kts = Number(els.aircraftSpeed.value || 0);
    asset.aircraft_endurance_hrs = Number(els.aircraftEndurance.value || 0);
    asset.aircraft_altitude_ft = Number(els.aircraftAltitude.value || 0);
  }

  return { mission, asset };
}

async function generatePattern() {
  if (!state.weatherReady) {
    const message = state.weatherGateMessage || 'Generate Pattern is disabled until live weather is fresh and complete.';
    els.patternStatus.textContent = message;
    els.mapStatus.textContent = message;
    return;
  }
  try {
    const payload = buildPatternPayload();
    const res = await fetch(appPath('/api/pattern.php'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || 'Pattern generation failed');
    state.latestPattern = data.pattern;
    renderPattern();
    setActionsEnabled(true);
  } catch (err) {
    els.patternStatus.textContent = `Error: ${err.message}`;
  }
}

function renderPattern() {
  const p = state.latestPattern;
  if (!p) return;

  const renderedCode = String(p.type || '').toUpperCase();
  const renderedName = searchPatternLabel(renderedCode);
  els.patternStatus.textContent = `${renderedName} (${renderedCode}) generated`;
  els.summaryDistance.textContent = `${num(p.total_distance_nm)} NM`;
  els.summaryTime.textContent = `${num(p.total_time_hrs)} hrs`;
  els.summaryPod.textContent = `${num(p.pod_percent)}%`;
  els.summaryNotes.textContent = p.notes || '--';
  els.mapStatus.textContent = 'Pattern rendered';

  const tbody = els.waypointTableBody.querySelector('tbody');
  tbody.innerHTML = '';

  const latlngs = [];
  (p.waypoints || []).forEach((wp, idx) => {
    const tr = document.createElement('tr');
    tr.innerHTML = `<td>${idx + 1}</td><td>${wp.label || ''}</td><td>${num(wp.bearing)}</td><td>${num(wp.distance_nm)}</td><td>${num(wp.elapsed_min)}</td><td>${num(wp.lat, 6)}, ${num(wp.lng, 6)}</td>`;
    tbody.appendChild(tr);
    latlngs.push([Number(wp.lat), Number(wp.lng)]);
  });

  if (state.patternLayer) {
    state.map.removeLayer(state.patternLayer);
  }

  const vessel = [];
  const aircraft = [];
  const fallback = [];
  (p.waypoints || []).forEach((wp) => {
    const ll = [Number(wp.lat), Number(wp.lng)];
    if ((wp.label || '').toLowerCase().startsWith('vessel')) vessel.push(ll);
    else if ((wp.label || '').toLowerCase().startsWith('aircraft')) aircraft.push(ll);
    else fallback.push(ll);
  });

  state.patternLayer = L.layerGroup();
  if (vessel.length > 1) state.patternLayer.addLayer(L.polyline(vessel, { pane: 'patternPane', color: '#0d8b8a', weight: 3 }));
  if (aircraft.length > 1) state.patternLayer.addLayer(L.polyline(aircraft, { pane: 'patternPane', color: '#f0a33b', weight: 3 }));
  if (fallback.length > 1) state.patternLayer.addLayer(L.polyline(fallback, { pane: 'patternPane', color: '#157f95', weight: 3 }));

  latlngs.forEach((ll, idx) => {
    const wp = (p.waypoints || [])[idx] || {};
    const label = String(wp.label || '').toLowerCase();
    let color = '#18a9a7';
    if (label.startsWith('vessel')) color = '#0d8b8a';
    if (label.startsWith('aircraft')) color = '#f0a33b';
    state.patternLayer.addLayer(L.circleMarker(ll, { pane: 'patternPane', radius: 4, color, fillColor: color, fillOpacity: 1, weight: 1.5 }));
  });

  state.patternLayer.addTo(state.map);
  if (latlngs.length > 1) {
    const bounds = L.latLngBounds(latlngs);
    if (state.datumMarker) bounds.extend(state.datumMarker.getLatLng());
    if (state.projectedMarker) bounds.extend(state.projectedMarker.getLatLng());
    state.map.fitBounds(bounds, { padding: [24, 24] });
  }

  if (state.projectedAreaCircle && state.projectedAreaCircle.bringToFront) state.projectedAreaCircle.bringToFront();
  if (state.projectedMarker && state.projectedMarker.bringToFront) state.projectedMarker.bringToFront();
  if (state.datumMarker && state.datumMarker.bringToFront) state.datumMarker.bringToFront();
}

async function saveMission() {
  if (!state.latestPattern) return;
  try {
    const payload = buildMissionSavePayload();
    const res = await fetch(appPath('/api/mission.php'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || 'Save failed');
    state.lastSavedMissionId = data.mission_id;
    els.savedCase.textContent = `Mission #${data.mission_id}`;
  } catch (err) {
    els.savedCase.textContent = `Save error: ${err.message}`;
  }
}

async function exportMission(format) {
  if (!state.latestPattern) return;
  const payload = buildMissionSavePayload();
  payload.format = format;
  const res = await fetch(`${appPath('/api/export.php')}?format=${encodeURIComponent(format)}`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  if (!res.ok) return;
  const blob = await res.blob();
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = `${(els.missionName.value || 'mission').replace(/[^a-z0-9_-]+/gi, '_')}.${format}`;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}

function buildMissionSavePayload() {
  const built = buildPatternPayload();
  const payload = {
    mission_name: els.missionName.value,
    mission: built.mission,
    asset: built.asset,
    pattern: state.latestPattern,
  };
  if (state.lastSavedMissionId) payload.mission_id = state.lastSavedMissionId;
  return payload;
}

function setActionsEnabled(enabled) {
  els.saveBtn.disabled = !enabled;
  document.querySelectorAll('.export-btn').forEach((b) => (b.disabled = !enabled));
}

function syncDepthChart() {
  const mode = els.depthMode.value;

  [state.depthTileLayer, state.localContourLayer, state.localContourLabelLayer].forEach((layer) => {
    if (state.map.hasLayer(layer)) state.map.removeLayer(layer);
  });

  if (mode === 'off') return;
  if (mode === 'openseamap' || mode === 'both') {
    state.depthTileLayer.addTo(state.map);
  }
  if (mode === 'local' || mode === 'both') {
    loadLocalContours().then(() => {
      state.localContourLayer.addTo(state.map);
      renderLocalContourLabels();
      state.localContourLabelLayer.addTo(state.map);
    }).catch(() => {
      els.mapStatus.textContent = 'Local contour file unavailable';
    });
  }
}

async function loadLocalContours() {
  if (state.localContoursLoaded) return;
  const geo = await shp('/data/bathymetry/bathy_1000m.zip');
  const features = Array.isArray(geo) ? geo.flatMap((g) => g.features || []) : (geo.features || []);
  state.localContourFeatures = { type: 'FeatureCollection', features };
  state.localContourLayer.clearLayers();
  state.localContourLayer.addData(state.localContourFeatures);
  state.localContoursLoaded = true;
}

function renderLocalContourLabels() {
  state.localContourLabelLayer.clearLayers();
  const zoom = state.map.getZoom();
  if (zoom < 8 || !state.localContourFeatures) return;

  const spacing = zoom < 9 ? 120 : zoom < 11 ? 88 : 64;
  const minStep = zoom < 9 ? 2000 : zoom < 11 ? 1000 : 500;
  const taken = [];

  state.localContourFeatures.features.forEach((f) => {
    const depth = Math.abs(Number((f.properties || {}).CONTOUR || 0));
    if (!depth || depth % minStep !== 0) return;
    const c = midpointForFeature(f);
    if (!c) return;
    const ll = L.latLng(c[1], c[0]);
    if (!state.map.getBounds().contains(ll)) return;
    const p = state.map.latLngToContainerPoint(ll);
    if (taken.some((t) => Math.hypot(t.x - p.x, t.y - p.y) < spacing)) return;
    taken.push({ x: p.x, y: p.y });
    const marker = L.marker(ll, {
      interactive: false,
      icon: L.divIcon({ className: 'depth-label', html: `<span>${depth}m</span>` }),
    });
    state.localContourLabelLayer.addLayer(marker);
  });
}

function midpointForFeature(f) {
  const g = f.geometry || {};
  const coords = g.type === 'LineString' ? g.coordinates : g.type === 'MultiLineString' ? g.coordinates.flat() : null;
  if (!coords || !coords.length) return null;
  return coords[Math.floor(coords.length / 2)] || null;
}

async function loadPreferences() {
  try {
    const res = await fetch(appPath('/api/preferences.php'));
    const data = await res.json();
    const p = data.preferences || {};
    const map = {
      mission_name: 'missionName', search_pattern: 'searchPattern', asset_type: 'assetType', object_type: 'objectType',
      speed_kts: 'speed', endurance_hrs: 'endurance', altitude_ft: 'altitude', min_safe_depth_m: 'minDepth',
      vessel_speed_kts: 'vesselSpeed', vessel_endurance_hrs: 'vesselEndurance', vessel_min_safe_depth_m: 'vesselMinDepth',
      aircraft_speed_kts: 'aircraftSpeed', aircraft_endurance_hrs: 'aircraftEndurance', aircraft_altitude_ft: 'aircraftAltitude',
      depth_mode: 'depthMode', auto_generate_pattern: 'autoGenerate', auto_refresh_weather: 'autoRefresh',
      map_view: 'mapView', last_lat: 'datumLat', last_lng: 'datumLng',
    };

    Object.entries(map).forEach(([source, target]) => {
      if (source === 'map_view') {
        state.mapView = p[source] || state.mapView;
        return;
      }
      if (p[source] === undefined || !els[target]) return;
      if (els[target].type === 'checkbox') els[target].checked = Boolean(p[source]);
      else els[target].value = p[source];
    });
    syncDepthChart();
  } catch (_err) {
    // ignore
  }
}

function queuePreferencesSave() {
  clearTimeout(state.preferencesTimer);
  state.preferencesTimer = setTimeout(savePreferences, 500);
}

async function savePreferences() {
  const preferences = {
    mission_name: els.missionName.value,
    search_pattern: els.searchPattern.value,
    asset_type: els.assetType.value,
    object_type: els.objectType.value,
    speed_kts: Number(els.speed.value || 0),
    endurance_hrs: Number(els.endurance.value || 0),
    altitude_ft: Number(els.altitude.value || 0),
    min_safe_depth_m: Number(els.minDepth.value || 0),
    vessel_speed_kts: Number(els.vesselSpeed.value || 0),
    vessel_endurance_hrs: Number(els.vesselEndurance.value || 0),
    vessel_min_safe_depth_m: Number(els.vesselMinDepth.value || 0),
    aircraft_speed_kts: Number(els.aircraftSpeed.value || 0),
    aircraft_endurance_hrs: Number(els.aircraftEndurance.value || 0),
    aircraft_altitude_ft: Number(els.aircraftAltitude.value || 0),
    depth_mode: els.depthMode.value,
    auto_generate_pattern: els.autoGenerate.checked,
    auto_refresh_weather: els.autoRefresh.checked,
    map_view: state.mapView,
    last_lat: Number(els.datumLat.value || 0),
    last_lng: Number(els.datumLng.value || 0),
  };

  await fetch(appPath('/api/preferences.php'), {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ preference_key: 'planner', preferences }),
  });
}

function num(v, digits = 1) {
  const n = Number(v);
  return Number.isFinite(n) ? n.toFixed(digits) : '--';
}
















function assessWeatherReadiness(data) {
  const wind = data && data.wind ? data.wind : {};
  const current = data && data.current ? data.current : {};
  const wave = data && data.wave ? data.wave : {};
  const daylight = data && data.daylight ? data.daylight : {};
  const hasRequired = [
    wind.speed_kts,
    wind.dir_deg,
    current.speed_kts,
    current.dir_deg,
    wave.height_m,
  ].every((v) => Number.isFinite(Number(v))) && typeof daylight.is_day === 'boolean';
  const fresh = data && data.data_fresh !== false;
  const staleCache = Boolean(data && data.cached_stale);
  if (!hasRequired) {
    return {
      ready: false,
      message: 'Generate Pattern locked: weather data is incomplete (wind/current/wave/daylight required).',
    };
  }
  if (!fresh || staleCache) {
    return {
      ready: false,
      message: 'Generate Pattern locked: weather is stale. Refresh to fetch fresh live conditions.',
    };
  }
  return {
    ready: true,
    message: 'Live weather is fresh and complete. Pattern generation is enabled.',
  };
}
function applyWeatherGateState(ready, message, tone) {
  state.weatherReady = Boolean(ready);
  state.weatherGateMessage = String(message || '');
  if (els.generateBtn) {
    els.generateBtn.disabled = !state.weatherReady;
  }
  if (!els.weatherGate) {
    return;
  }
  const resolvedTone = tone || (state.weatherReady ? 'ok' : 'warn');
  els.weatherGate.textContent = state.weatherGateMessage;
  els.weatherGate.classList.remove('weather-gate-ok', 'weather-gate-warn', 'weather-gate-pending');
  els.weatherGate.classList.add(`weather-gate-${resolvedTone}`);
}