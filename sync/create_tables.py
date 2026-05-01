#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
create_tables.py -- Create cc_applications and cc_applications_audit tables.

Usage:
    python create_tables.py            # create tables (safe to re-run)
    python create_tables.py --drop     # drop and recreate tables (DESTROYS DATA)
"""
from __future__ import print_function, unicode_literals

import argparse
import os
import sys

import mysql.connector
from dotenv import load_dotenv

load_dotenv()

DB_CONFIG = {
    "host":     os.environ["DB_HOST"],
    "user":     os.environ["DB_USER"],
    "password": os.environ["DB_PASS"],
    "database": os.environ["DB_NAME"],
}

MASTER_TABLE = os.environ.get("MASTER_TABLE", "cc_applications")
AUDIT_TABLE  = os.environ.get("AUDIT_TABLE",  "cc_applications_audit")

DROP_STATEMENTS = [
    "DROP TABLE IF EXISTS `{audit}`".format(audit=AUDIT_TABLE),
    "DROP TABLE IF EXISTS `{master}`".format(master=MASTER_TABLE),
]

CREATE_STATEMENTS = [
    # Master table
    """
    CREATE TABLE IF NOT EXISTS `{master}` (
      `id`                            INT          NOT NULL  COMMENT 'install_source from sheet',
      `user_id`                       INT,
      `phone_number`                  VARCHAR(15),
      `full_name`                     VARCHAR(255),
      `signup_date`                   DATE,
      `dob`                           DATE,
      `signup_credit_score`           INT,
      `install_source`                INT,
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
      `agent_remarks`                 TEXT,
      `agent_status`                  VARCHAR(100),
      `delivery_status`               VARCHAR(100),
      `delivery_partner`              VARCHAR(100),
      `tracking_id`                   VARCHAR(100),
      `dispatch_date`                 DATE,
      `last_update_date_time`         DATETIME,
      `first_fd_date`                 DATE,
      `last_fd_date`                  DATE,
      `fd_count`                      INT,
      `threshold_event_time`          DATETIME,
      `cc_threshold`                  INT,
      `cc_threshold_value`            VARCHAR(50),
      `fd_amount`                     DECIMAL(12,2) DEFAULT NULL,
      `Partner_Name`                  VARCHAR(100),
      `lead_status`  ENUM('new','in_progress','kyc_pending','kyc_started','approved')
                     NOT NULL DEFAULT 'new',
      `comments`     VARCHAR(255),
      `comments1`    VARCHAR(50) COMMENT 'Latest timestamp seen in the row',
      `created_at`   DATETIME NOT NULL,
      `updated_at`   DATETIME NOT NULL,
      PRIMARY KEY (`id`),
      KEY `idx_lead_status` (`lead_status`),
      KEY `idx_partner`     (`Partner_Name`),
      KEY `idx_updated_at`  (`updated_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    """.format(master=MASTER_TABLE),

    # Audit table
    """
    CREATE TABLE IF NOT EXISTS `{audit}` (
      `id`           BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
      `record_id`    INT              NOT NULL COMMENT 'References {master}.id',
      `field_name`   VARCHAR(100)     NOT NULL,
      `old_value`    TEXT,
      `new_value`    TEXT,
      `sync_run_id`  CHAR(36)         NOT NULL COMMENT 'UUID grouping one full sync run',
      `changed_at`   DATETIME         NOT NULL,
      PRIMARY KEY (`id`),
      KEY `idx_record_id`  (`record_id`),
      KEY `idx_sync_run`   (`sync_run_id`),
      KEY `idx_changed_at` (`changed_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    """.format(audit=AUDIT_TABLE, master=MASTER_TABLE),
]


def main():
    parser = argparse.ArgumentParser(description="Create Fintra CC application tables")
    parser.add_argument(
        "--drop",
        action="store_true",
        help="Drop existing tables before creating (WARNING: destroys all data)",
    )
    args = parser.parse_args()

    if args.drop:
        print("WARNING: --drop will permanently delete all data in '{0}' and '{1}'.".format(
            MASTER_TABLE, AUDIT_TABLE))
        confirm = raw_input("Type YES to confirm: ").strip()
        if confirm != "YES":
            print("Aborted.")
            sys.exit(0)

    try:
        conn = mysql.connector.connect(**DB_CONFIG)
        cur  = conn.cursor()
        print("Connected to {host}/{database}".format(**DB_CONFIG))
    except Exception as e:
        print("ERROR: Could not connect to database: {0}".format(e))
        sys.exit(1)

    try:
        if args.drop:
            for sql in DROP_STATEMENTS:
                table = sql.split("`")[1]
                cur.execute(sql)
                print("Dropped table `{0}`".format(table))

        for sql in CREATE_STATEMENTS:
            cur.execute(sql)

        conn.commit()

        # Confirm tables exist and show row counts
        print("")
        for table in [MASTER_TABLE, AUDIT_TABLE]:
            cur.execute("SELECT COUNT(*) FROM `{0}`".format(table))
            count = cur.fetchone()[0]
            print("  [OK] `{0}`  ({1} rows)".format(table, count))

        print("\nDone.")

    except Exception as e:
        conn.rollback()
        print("ERROR: {0}".format(e))
        sys.exit(1)
    finally:
        cur.close()
        conn.close()


if __name__ == "__main__":
    main()
