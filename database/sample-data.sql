
USE opsbridge_db;

INSERT IGNORE INTO sla_policies
(priority, description, response_minutes, resolution_minutes)
VALUES
('P1', 'Critical - Complete service outage', 15, 240),
('P2', 'High - Major service degradation', 30, 480),
('P3', 'Medium - Limited service impact', 120, 1440),
('P4', 'Low - Minor issue or request', 240, 4320);

INSERT IGNORE INTO servers
(hostname, operating_system, environment, status, description)
VALUES
('DEMO-WEB-01', 'Ubuntu 24.04', 'testing',
 'unknown', 'Sample Apache web server'),

('DEMO-WEB-02', 'Ubuntu 24.04', 'testing',
 'unknown', 'Sample application server'),

('DEMO-DB-01', 'Amazon RDS MySQL', 'testing',
 'unknown', 'Sample database inventory record');

