CREATE DATABASE IF NOT EXISTS sar_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sar_app;

CREATE USER IF NOT EXISTS 'sar_app_user'@'localhost' IDENTIFIED BY 'sar_app_password';
GRANT ALL PRIVILEGES ON sar_app.* TO 'sar_app_user'@'localhost';

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  full_name VARCHAR(160) NULL,
  password VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'user',
  force_password_change TINYINT(1) NOT NULL DEFAULT 0,
  password_changed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS missions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  mission_name VARCHAR(180) NOT NULL,
  sar_case_number VARCHAR(80) NULL,
  incident_type VARCHAR(120) NULL,
  object_type VARCHAR(120) NULL,
  datum_lat DECIMAL(10,6) NOT NULL,
  datum_lng DECIMAL(10,6) NOT NULL,
  datum_time DATETIME NOT NULL,
  wind_speed_kts DECIMAL(8,2) NULL,
  wind_dir_deg DECIMAL(8,2) NULL,
  current_speed_kts DECIMAL(8,2) NULL,
  current_dir_deg DECIMAL(8,2) NULL,
  drift_speed_kts DECIMAL(8,2) NULL,
  drift_dir_deg DECIMAL(8,2) NULL,
  visibility_nm DECIMAL(8,2) NULL,
  sea_state INT NULL,
  day_night ENUM('day','night','auto') NOT NULL DEFAULT 'auto',
  datum_method VARCHAR(80) NOT NULL DEFAULT 'IAMSAR_LEEWAY_CURRENT',
  status ENUM('planning','active','complete','suspended') NOT NULL DEFAULT 'planning',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_missions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mission_assets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mission_id BIGINT UNSIGNED NOT NULL,
  asset_name VARCHAR(160) NULL,
  asset_type ENUM('coast_guard_vessel','helicopter','fixed_wing','rib','mixed') NOT NULL DEFAULT 'coast_guard_vessel',
  asset_classification VARCHAR(120) NULL,
  jcaa_wake_class ENUM('light','medium','heavy','super_heavy') NULL,
  search_pattern ENUM('SS','VS','TS','PS','OS','AS','CSC') NOT NULL DEFAULT 'SS',
  sweep_width_nm DECIMAL(8,2) NULL,
  track_spacing_nm DECIMAL(8,2) NULL,
  speed_kts DECIMAL(8,2) NULL,
  endurance_hrs DECIMAL(8,2) NULL,
  on_station_time DATETIME NULL,
  pod_percent DECIMAL(6,2) NULL,
  sub_area_id BIGINT UNSIGNED NULL,
  CONSTRAINT fk_assets_mission FOREIGN KEY (mission_id) REFERENCES missions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sub_areas (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mission_id BIGINT UNSIGNED NOT NULL,
  label VARCHAR(80) NOT NULL,
  priority INT NOT NULL DEFAULT 1,
  assigned_asset_id BIGINT UNSIGNED NULL,
  CONSTRAINT fk_subareas_mission FOREIGN KEY (mission_id) REFERENCES missions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pattern_waypoints (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mission_id BIGINT UNSIGNED NOT NULL,
  asset_id BIGINT UNSIGNED NOT NULL,
  leg_number INT NOT NULL,
  waypoint_order INT NOT NULL,
  lat DECIMAL(10,6) NOT NULL,
  lng DECIMAL(10,6) NOT NULL,
  leg_label VARCHAR(100) NULL,
  elapsed_min DECIMAL(10,2) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_waypoints_mission FOREIGN KEY (mission_id) REFERENCES missions(id) ON DELETE CASCADE,
  CONSTRAINT fk_waypoints_asset FOREIGN KEY (asset_id) REFERENCES mission_assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS drift_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mission_id BIGINT UNSIGNED NOT NULL,
  logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  datum_lat DECIMAL(10,6) NOT NULL,
  datum_lng DECIMAL(10,6) NOT NULL,
  wind_speed_kts DECIMAL(8,2) NULL,
  wind_dir_deg DECIMAL(8,2) NULL,
  current_speed_kts DECIMAL(8,2) NULL,
  leeway_component DECIMAL(8,2) NULL,
  total_drift_kts DECIMAL(8,2) NULL,
  uncertainty_radius_nm DECIMAL(8,2) NULL,
  CONSTRAINT fk_drift_mission FOREIGN KEY (mission_id) REFERENCES missions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_preferences (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  preference_key VARCHAR(120) NOT NULL DEFAULT 'planner',
  preferences_json JSON NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_user_pref (user_id),
  CONSTRAINT fk_preferences_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;