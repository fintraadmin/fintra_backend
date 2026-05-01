#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
sync_lead_tracker.py -- Copy lead_status, comments, comment1, fd_amount from cc_applications
                         into fintracms.lead_tracker, keyed on id.

Reads from the master DB (cc_applications) and upserts into fintracms.lead_tracker.
Both databases are assumed to be on the same MySQL host.

Usage:
    python sync_lead_tracker.py              # live upsert
    python sync_lead_tracker.py --dry-run    # print what would be upserted, no writes
"""
from __future__ import print_function, unicode_literals

import argparse
import logging
import os
import sys
from datetime import datetime

import mysql.connector
from dotenv import load_dotenv

load_dotenv()

# ── Logging ───────────────────────────────────────────────────────────────────
_fmt = logging.Formatter("%(asctime)s  %(levelname)-8s  %(message)s")
_sh  = logging.StreamHandler()
_sh.setFormatter(_fmt)
_fh  = logging.FileHandler(
    os.path.join(os.path.dirname(os.path.abspath(__file__)), "sync_lead_tracker.log")
)
_fh.setFormatter(_fmt)

log = logging.getLogger(__name__)
log.setLevel(logging.INFO)
log.addHandler(_sh)
log.addHandler(_fh)

# ── Config ────────────────────────────────────────────────────────────────────
_HOST = os.environ["DB_HOST"]
_USER = os.environ["DB_USER"]
_PASS = os.environ["DB_PASS"]

SOURCE_DB  = os.environ["DB_NAME"]
TARGET_DB  = os.environ.get("CMS_DB_NAME", "fintracms")

MASTER_TABLE  = os.environ.get("MASTER_TABLE", "cc_applications")
TRACKER_TABLE = os.environ.get("TRACKER_TABLE", "lead_tracker")

SOURCE_CONFIG = {"host": _HOST, "user": _USER, "password": _PASS, "database": SOURCE_DB}
TARGET_CONFIG = {"host": _HOST, "user": _USER, "password": _PASS, "database": TARGET_DB}


# ── Fetch from master ─────────────────────────────────────────────────────────
def fetch_source_rows(cur):
    cur.execute(
        "SELECT id, lead_status, comments, comments1, fd_amount FROM `{0}`".format(MASTER_TABLE)
    )
    cols = [d[0] for d in cur.description]
    return [dict(zip(cols, row)) for row in cur.fetchall()]


# ── Update lead_tracker ───────────────────────────────────────────────────────
def update_row(cur, row, now, dry_run):
    record_id   = row["id"]
    lead_status = row["lead_status"]
    comments    = row["comments"]
    comment1    = row["comments1"]
    fd_amount   = row["fd_amount"]

    if dry_run:
        log.info("[DRY-RUN] id=%-6s  lead_status=%-12s  fd_amount=%s  comments=%s  comment1=%s",
                 record_id, lead_status, fd_amount, comments, comment1)
        return True

    set_parts = ["lead_status = %s", "comments = %s", "comment1 = %s"]
    params    = [lead_status, comments, comment1]

    if fd_amount is not None:
        set_parts.append("fd_amount = %s")
        params.append(fd_amount)

    params.extend([now, record_id])
    sql = "UPDATE `{table}` SET {sets}, updated_at = %s WHERE id = %s".format(
        table=TRACKER_TABLE, sets=", ".join(set_parts)
    )
    cur.execute(sql, params)
    return cur.rowcount > 0


# ── Entry point ───────────────────────────────────────────────────────────────
def main():
    parser = argparse.ArgumentParser(
        description="Sync lead_status/comments/comments1 -> fintracms.lead_tracker"
    )
    parser.add_argument(
        "--dry-run",
        action="store_true",
        help="Print rows that would be upserted without writing to the database",
    )
    args = parser.parse_args()

    log.info("=== lead_tracker sync  source=%s.%s  target=%s.%s  dry_run=%s ===",
             SOURCE_DB, MASTER_TABLE, TARGET_DB, TRACKER_TABLE, args.dry_run)

    # Connect to source
    try:
        src_conn = mysql.connector.connect(**SOURCE_CONFIG)
        src_cur  = src_conn.cursor()
        log.info("Connected to source: %s/%s", _HOST, SOURCE_DB)
    except Exception as e:
        log.error("Cannot connect to source DB: %s", e)
        sys.exit(1)

    # Connect to target
    try:
        tgt_conn = mysql.connector.connect(**TARGET_CONFIG)
        tgt_cur  = tgt_conn.cursor()
        log.info("Connected to target: %s/%s", _HOST, TARGET_DB)
    except Exception as e:
        log.error("Cannot connect to target DB: %s", e)
        src_cur.close()
        src_conn.close()
        sys.exit(1)

    # Fetch source rows
    try:
        rows = fetch_source_rows(src_cur)
        log.info("Fetched %d rows from %s.%s", len(rows), SOURCE_DB, MASTER_TABLE)
    except Exception as e:
        log.error("Failed to fetch source rows: %s", e)
        src_cur.close()
        src_conn.close()
        tgt_cur.close()
        tgt_conn.close()
        sys.exit(1)

    src_cur.close()
    src_conn.close()

    # Update target
    now = datetime.utcnow()
    synced = not_found = err = 0
    for row in rows:
        try:
            matched = update_row(tgt_cur, row, now, args.dry_run)
            if not args.dry_run:
                tgt_conn.commit()
            if matched:
                synced += 1
            else:
                not_found += 1
                log.warning("id=%s  not found in %s.%s -- skipped",
                            row.get("id"), TARGET_DB, TRACKER_TABLE)
        except Exception as e:
            if not args.dry_run:
                tgt_conn.rollback()
            log.error("id=%s  error: %s", row.get("id"), e, exc_info=True)
            err += 1

    tgt_cur.close()
    tgt_conn.close()

    print("")
    print("  Records synced  : {0}".format(synced))
    print("  Not found       : {0}".format(not_found))
    print("  Errors          : {0}".format(err))
    print("  Total processed : {0}".format(len(rows)))
    print("")
    log.info("=== Done: %d synced, %d not found, %d errors ===", synced, not_found, err)


if __name__ == "__main__":
    main()
