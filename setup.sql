-- setup.sql
-- Run this in Supabase SQL Editor

-- 1. Sessions Table
CREATE TABLE IF NOT EXISTS mp3_sessions (
    id TEXT PRIMARY KEY,
    data TEXT NOT NULL,
    timestamp INTEGER NOT NULL
);

-- 2. Master List Table (Replacing external dependency)
CREATE TABLE IF NOT EXISTS mp3_master_list (
    "BiometricsID" TEXT PRIMARY KEY,
    "FirstName" TEXT,
    "LastName" TEXT,
    "Department" TEXT,
    "Role" TEXT
);

-- 3. Users Table (For Authentication)
CREATE TABLE IF NOT EXISTS mp3_users (
    username TEXT PRIMARY KEY,
    password TEXT NOT NULL,
    role TEXT,
    empcode TEXT,
    last_login TIMESTAMP WITH TIME ZONE
);

-- 4. Authorized Managers Table
CREATE TABLE IF NOT EXISTS mp3_authorized (
    "BiometricsID" TEXT PRIMARY KEY REFERENCES mp3_master_list("BiometricsID"),
    fullname TEXT
);

-- 5. Authorized Clients Table
CREATE TABLE IF NOT EXISTS mp3_clients (
    "BiometricsID" TEXT PRIMARY KEY REFERENCES mp3_master_list("BiometricsID"),
    fullname TEXT
);

-- 6. App State Table (JSON Storage)
CREATE TABLE IF NOT EXISTS mp3_state (
    key TEXT PRIMARY KEY,
    data JSONB NOT NULL
);

-- 7. Alarms Table
CREATE TABLE IF NOT EXISTS mp3_alarms (
    id TEXT PRIMARY KEY,
    time TEXT NOT NULL,
    title TEXT NOT NULL,
    file TEXT NOT NULL,
    enabled BOOLEAN DEFAULT true,
    last_fired TEXT
);

-- 8. Playlists Table
CREATE TABLE IF NOT EXISTS mp3_playlists (
    name TEXT PRIMARY KEY,
    songs JSONB NOT NULL
);

-- 9. INITIAL DATA

-- Default IT User (Password: password)
INSERT INTO mp3_users (username, password, role, empcode)
VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'admin')
ON CONFLICT (username) DO NOTHING;

-- Master List entry for IT User
INSERT INTO mp3_master_list ("BiometricsID", "FirstName", "LastName", "Department", "Role")
VALUES ('admin', 'System', 'Administrator', 'Information Technology Department - LRN', 'admin')
ON CONFLICT ("BiometricsID") DO NOTHING;

-- Initial State
INSERT INTO mp3_state (key, data) VALUES 
('global', '{"track": null, "status": "stopped", "start_ts": 0, "pause_seek": 0, "volume": 1, "queue": [], "queue_index": -1}'),
('clients', '{}'),
('alarms', '{"last_event": null}')
ON CONFLICT (key) DO NOTHING;

-- --- MOCK DATA ---

-- Sample Employees
INSERT INTO mp3_master_list ("BiometricsID", "FirstName", "LastName", "Department", "Role") VALUES 
('1001', 'John', 'Doe', 'Production Department', 'Manager'),
('1002', 'Jane', 'Smith', 'Quality Assurance', 'Supervisor'),
('1003', 'Bobby', 'Tables', 'Warehouse', 'Staff'),
('2001', 'Alice', 'Wonder', 'Administration', 'Manager'),
('3001', 'Canteen', 'Speaker', 'Facilities', 'System')
ON CONFLICT DO NOTHING;

-- Sample Users (Login enabled)
INSERT INTO mp3_users (username, password, role, empcode) VALUES 
('1001', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'manager', 'EMP1001'),
('1002', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'manager', 'EMP1002'),
('3001', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'client', 'CLIENT3001')
ON CONFLICT DO NOTHING;

-- Authorized Managers (Can access Host Panel)
INSERT INTO mp3_authorized ("BiometricsID", fullname) VALUES 
('1001', 'John Doe'),
('1002', 'Jane Smith')
ON CONFLICT DO NOTHING;

-- Authorized Clients (Can access Client Device Login)
INSERT INTO mp3_clients ("BiometricsID", fullname) VALUES 
('3001', 'Canteen Speaker')
ON CONFLICT DO NOTHING;

-- Sample Alarms (Chimes)
INSERT INTO mp3_alarms (id, time, title, file, enabled) VALUES 
('slot_1', '07:30', 'Morning Shift Start', 'Morning_Chime.mp3', true),
('slot_2', '12:00', 'Lunch Break', 'Lunch_Bell.mp3', true),
('slot_3', '13:00', 'Afternoon Shift Start', 'Morning_Chime.mp3', true),
('slot_4', '17:30', 'Shift End', 'Outro_Music.mp3', true)
ON CONFLICT DO NOTHING;

-- Sample Playlists
INSERT INTO mp3_playlists (name, songs) VALUES 
('Canteen Relax', '["Hey_Brother.mp3", "Never_Gonna_Give_You_Up.mp3"]'),
('Productivity Mix', '["bad_guy.mp3", "Not_Afraid.mp3"]')
ON CONFLICT DO NOTHING;
