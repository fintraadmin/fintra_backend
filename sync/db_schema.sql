-- Master table: one row per application; id = install_source from the Google Sheet
CREATE TABLE IF NOT EXISTS `cc_applications` (
  `id`                            INT          NOT NULL  COMMENT 'install_source from sheet',
  `user_id`                       INT,
  `phone_number`                  VARCHAR(15),
  `full_name`                     VARCHAR(255),
  `signup_date`                   DATE,
  `dob`                           DATE,
  `signup_credit_score`           INT,
  `install_source`                INT,

  -- Timestamp funnel
  `ph_no_entered_time`            DATETIME,
  `ph_no_verified_time`           DATETIME,
  `email_entered_time`            DATETIME,
  `email_verified_time`           DATETIME,
  `pan_entered_time`              DATETIME,
  `pan_verified_time`             DATETIME,
  `aadhaar_entered_time`          DATETIME,
  `aadhaar_verified_time`         DATETIME,
  `application_submitted_time`    DATETIME,
  `bank_acc_verified_time`        DATETIME,
  `fd_payment_initiated_time`     DATETIME,
  `fd_payment_failed_time`        DATETIME,
  `fd_payment_success_time`       DATETIME,
  `vkyc_started_time`             DATETIME,
  `vkyc_skipped_time`             DATETIME,
  `vkyc_location_mismatch_time`   DATETIME,
  `vkyc_failed_time`              DATETIME,
  `fd_booked_time`                DATETIME,
  `virtual_card_activated_time`   DATETIME,
  `physical_card_activated_time`  DATETIME,

  -- Agent / delivery
  `agent_remarks`                 TEXT,
  `agent_status`                  VARCHAR(100),
  `delivery_status`               VARCHAR(100),
  `delivery_partner`              VARCHAR(100),
  `tracking_id`                   VARCHAR(100),
  `dispatch_date`                 DATE,
  `last_update_date_time`         DATETIME,

  -- FD / threshold
  `first_fd_date`                 DATE,
  `last_fd_date`                  DATE,
  `fd_count`                      INT,
  `threshold_event_time`          DATETIME,
  `cc_threshold`                  INT,
  `cc_threshold_value`            VARCHAR(50),
  `fd_amount`                     DECIMAL(12,2)  COMMENT 'Derived from cc_threshold; FD amount for the application',
  `Partner_Name`                  VARCHAR(100),

  -- Computed status fields (written by sheet_sync.py)
  `lead_status`  ENUM('new','in_progress','kyc_pending','kyc_started','approved') NOT NULL DEFAULT 'new',
  `comments`     VARCHAR(255),
  `comments1`    VARCHAR(50)   COMMENT 'Latest timestamp seen in the row (max of all *_time columns)',

  `created_at`   DATETIME     NOT NULL,
  `updated_at`   DATETIME     NOT NULL,

  PRIMARY KEY (`id`),
  KEY `idx_lead_status`  (`lead_status`),
  KEY `idx_partner`      (`Partner_Name`),
  KEY `idx_updated_at`   (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Audit table: one row per field change; sync_run_id groups a full sync run together
CREATE TABLE IF NOT EXISTS `cc_applications_audit` (
  `id`           BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `record_id`    INT              NOT NULL  COMMENT 'References cc_applications.id',
  `field_name`   VARCHAR(100)     NOT NULL,
  `old_value`    TEXT,
  `new_value`    TEXT,
  `sync_run_id`  CHAR(36)         NOT NULL  COMMENT 'UUID — groups all changes from one sync run',
  `changed_at`   DATETIME         NOT NULL,

  PRIMARY KEY (`id`),
  KEY `idx_record_id`  (`record_id`),
  KEY `idx_sync_run`   (`sync_run_id`),
  KEY `idx_changed_at` (`changed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
