-- Report sharing and monthly schedules. Apply after 002_ai_reports.sql.
CREATE TABLE IF NOT EXISTS report_schedules (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    template_slug VARCHAR(80) NOT NULL,
    cadence ENUM('monthly') NOT NULL DEFAULT 'monthly',
    run_day TINYINT UNSIGNED NOT NULL,
    filters JSON NOT NULL,
    recipients JSON NOT NULL,
    next_run_at DATETIME NOT NULL,
    last_run_at DATETIME NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_report_schedules_due(is_active,next_run_at),
    INDEX idx_report_schedules_user(user_id,created_at),
    FOREIGN KEY(user_id) REFERENCES admins(id) ON DELETE CASCADE,
    CONSTRAINT chk_report_schedule_day CHECK(run_day BETWEEN 1 AND 28)
) ENGINE=InnoDB;

INSERT IGNORE INTO schema_migrations(version) VALUES ('003_report_features');
