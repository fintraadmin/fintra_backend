#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
sheet_sync.py -- Sync Google Sheet -> MySQL master table for Fintra CC applications.

For each row it:
  1. Computes lead_status / comments from the timestamp pipeline.
  2. Computes comments1  = latest timestamp seen in the row (progress marker).
  3. Upserts the master table keyed on  install_source == DB id.
  4. Writes every field-level change to the audit table (idempotent).

Modes:
    python sheet_sync.py              # normal run -- updates master + audit
    python sheet_sync.py --verify     # print diffs, skip master writes, audit still written
    python sheet_sync.py --dry-run    # print diffs, skip all DB writes
"""
from __future__ import print_function, unicode_literals

import argparse
import logging
import os
import uuid
from datetime import datetime

import gspread
import mysql.connector
from dotenv import load_dotenv
from google.oauth2.service_account import Credentials

load_dotenv()

# ── Logging ───────────────────────────────────────────────────────────────────
# handlers= parameter in basicConfig was added in Python 3.2; configure manually here.
_log_fmt = logging.Formatter("%(asctime)s  %(levelname)-8s  %(message)s")
_sh = logging.StreamHandler()
_sh.setFormatter(_log_fmt)
_fh = logging.FileHandler(
    os.path.join(os.path.dirname(os.path.abspath(__file__)), "sync.log")
)
_fh.setFormatter(_log_fmt)

log = logging.getLogger(__name__)
log.setLevel(logging.INFO)
log.addHandler(_sh)
log.addHandler(_fh)


# ── Config ────────────────────────────────────────────────────────────────────
SHEET_ID    = os.environ["GOOGLE_SHEET_ID"]
SHEET_TAB   = os.environ.get("GOOGLE_SHEET_TAB", "0")
CREDS_FILE  = os.environ.get(
    "GOOGLE_CREDS_FILE",
    os.path.join(os.path.dirname(os.path.abspath(__file__)), "service_account.json"),
)

DB_CONFIG = {
    "host":     os.environ["DB_HOST"],
    "user":     os.environ["DB_USER"],
    "password": os.environ["DB_PASS"],
    "database": os.environ["DB_NAME"],
}

MASTER_TABLE = os.environ.get("MASTER_TABLE", "cc_applications")
AUDIT_TABLE  = os.environ.get("AUDIT_TABLE",  "cc_applications_audit")


# ── Pipeline / status logic ───────────────────────────────────────────────────
#
# lead_status values:
#   new          -- no sheet activity at all
#   in_progress  -- signup through bank/pan/fd stages (before KYC)
#   kyc_pending  -- aadhaar verified, vKYC not yet started
#   kyc_started  -- vKYC started, FD not yet booked
#   approved     -- FD booked
#
# email_verified only advances the pipeline past FD payment when
# fd_payment_success_time is also set (email is captured early in the app).

def compute_lead_status(row):
    def has(col):
        return bool(row.get(col))

    if has("fd_booked_time"):
        return "approved",    "vKYC Successful, FD Booked"
    if has("vkyc_started_time"):
        return "kyc_started", "vKYC Started, FD Booking Pending"
    if has("aadhaar_verified_time"):
        return "kyc_pending", "Aadhaar Verified, vKYC Pending"
    if has("email_verified_time") and has("fd_payment_success_time"):
        return "in_progress", "Email Verified, Aadhaar Verification Pending"
    if has("fd_payment_success_time"):
        return "in_progress", "FD Payment Successful, Email Verification Pending"
    if has("fd_payment_initiated_time"):
        return "in_progress", "FD Payment Initiated, Payment Success Pending"
    if has("bank_acc_verified_time"):
        return "in_progress", "Bank Account Verified, FD Payment Pending"
    if has("pan_verified_time"):
        return "in_progress", "PAN Verified, Bank Account Verification Pending"
    if has("ph_no_verified_time"):
        return "in_progress", "Phone Verified, PAN Verification Pending"
    if has("ph_no_entered_time"):
        return "in_progress", "Signed Up, Phone Verification Pending"
    return "new", None


# ── Latest-timestamp helper (comments1) ──────────────────────────────────────
TIMESTAMP_COLS = [
    "ph_no_entered_time", "ph_no_verified_time",
    "email_entered_time", "email_verified_time",
    "pan_entered_time", "pan_verified_time",
    "aadhaar_entered_time", "aadhaar_verified_time",
    "application_submitted_time", "bank_acc_verified_time",
    "fd_payment_initiated_time", "fd_payment_failed_time", "fd_payment_success_time",
    "vkyc_started_time", "vkyc_skipped_time", "vkyc_location_mismatch_time",
    "vkyc_failed_time", "fd_booked_time",
    "virtual_card_activated_time", "physical_card_activated_time",
    "last_update_date_time", "threshold_event_time",
]

def latest_timestamp(row):
    vals = [str(row[c]).strip() for c in TIMESTAMP_COLS if row.get(c)]
    return max(vals) if vals else None


# ── Google Sheets ─────────────────────────────────────────────────────────────
def fetch_sheet_rows():
    scopes = ["https://www.googleapis.com/auth/spreadsheets.readonly"]
    creds  = Credentials.from_service_account_file(CREDS_FILE, scopes=scopes)
    gc     = gspread.authorize(creds)
    sh     = gc.open_by_key(SHEET_ID)

    try:
        ws = sh.get_worksheet(int(SHEET_TAB))
    except (ValueError, TypeError):
        ws = sh.worksheet(SHEET_TAB)

    rows = ws.get_all_records(default_blank=None)
    log.info("Fetched %d rows from sheet", len(rows))
    return rows


# ── Row normalisation ─────────────────────────────────────────────────────────
SHEET_COLUMNS = [
    "user_id", "phone_number", "full_name", "signup_date", "dob",
    "signup_credit_score", "install_source",
    "ph_no_entered_time", "ph_no_verified_time",
    "email_entered_time", "email_verified_time",
    "pan_entered_time", "pan_verified_time",
    "aadhaar_entered_time", "aadhaar_verified_time",
    "application_submitted_time", "bank_acc_verified_time",
    "fd_payment_initiated_time", "fd_payment_failed_time", "fd_payment_success_time",
    "vkyc_started_time", "vkyc_skipped_time", "vkyc_location_mismatch_time",
    "vkyc_failed_time", "fd_booked_time",
    "virtual_card_activated_time", "physical_card_activated_time",
    "agent_remarks", "agent_status",
    "delivery_status", "delivery_partner", "tracking_id",
    "dispatch_date", "last_update_date_time",
    "first_fd_date", "last_fd_date", "fd_count",
    "threshold_event_time", "cc_threshold", "cc_threshold_value",
    "Partner_Name",
]


def normalise(raw):
    """Empty strings -> None; trim whitespace; whole-number floats -> int."""
    out = {}
    for k, v in raw.items():
        if isinstance(v, (str, unicode)):
            v = v.strip() or None
        elif isinstance(v, float) and v.is_integer():
            v = int(v)
        out[k] = v
    return out


# ── DB helpers ────────────────────────────────────────────────────────────────
def get_existing(cur, record_id):
    cur.execute(
        "SELECT * FROM `{0}` WHERE id = %s".format(MASTER_TABLE),
        (record_id,),
    )
    row = cur.fetchone()
    if row is None:
        return None
    return dict(zip([d[0] for d in cur.description], row))


def as_str(v):
    return str(v).strip() if v is not None else None


def _audit_already_recorded(cur, record_id, field_name, new_value):
    """Return True if the last audit entry for this field already has the same value."""
    cur.execute(
        "SELECT new_value FROM `{0}` "
        "WHERE record_id = %s AND field_name = %s "
        "ORDER BY changed_at DESC LIMIT 1".format(AUDIT_TABLE),
        (record_id, field_name),
    )
    last = cur.fetchone()
    return last is not None and as_str(last[0]) == as_str(new_value)


def _write_audit(cur, record_id, field_name, old_value, new_value, sync_run_id, ts):
    if _audit_already_recorded(cur, record_id, field_name, as_str(new_value)):
        log.debug("[%s] audit skip (no change)  %s = %r", record_id, field_name, new_value)
        return
    cur.execute(
        "INSERT INTO `{0}` "
        "(record_id, field_name, old_value, new_value, sync_run_id, changed_at) "
        "VALUES (%s, %s, %s, %s, %s, %s)".format(AUDIT_TABLE),
        (record_id, field_name, as_str(old_value), as_str(new_value), sync_run_id, ts),
    )
    log.debug("[%s] audit written  %s: %r -> %r", record_id, field_name, old_value, new_value)


def upsert(cur, row, lead_status, comments, comments1, sync_run_id, verify, dry_run, debug):
    record_id = int(row["install_source"])
    existing  = get_existing(cur, record_id)
    now       = datetime.utcnow()

    if existing is None:
        log.info(
            "[%s] NEW RECORD  lead_status=%s  comments=%s  comments1=%s",
            record_id, lead_status, comments, comments1,
        )
        if verify:
            log.info("[VERIFY] [%s] Would INSERT -- master table not updated", record_id)
            _write_audit(cur, record_id, "__INSERT__", None, lead_status, sync_run_id, now)
            return
        if dry_run:
            return

        fd_amount = row.get("cc_threshold")
        cols   = SHEET_COLUMNS + ["lead_status", "comments", "comments1", "fd_amount", "created_at", "updated_at"]
        vals   = [row.get(c) for c in SHEET_COLUMNS] + [lead_status, comments, comments1, fd_amount, now, now]
        colstr = ", ".join("`" + c + "`" for c in cols)
        ph     = ", ".join(["%s"] * len(cols))
        cur.execute(
            "INSERT INTO `{table}` (id, {colstr}) VALUES (%s, {ph})".format(
                table=MASTER_TABLE, colstr=colstr, ph=ph,
            ),
            [record_id] + vals,
        )
        _write_audit(cur, record_id, "__INSERT__", None, lead_status, sync_run_id, now)
        log.info("[%s] Inserted", record_id)

    else:
        new_vals = dict((c, row.get(c)) for c in SHEET_COLUMNS)
        new_vals["lead_status"] = lead_status
        new_vals["comments"]    = comments
        new_vals["comments1"]   = comments1
        new_vals["fd_amount"]   = row.get("cc_threshold")

        changes = dict(
            (col, (existing.get(col), new_val))
            for col, new_val in new_vals.items()
            if as_str(existing.get(col)) != as_str(new_val)
        )

        if not changes:
            log.debug("[%s] No changes", record_id)
            if debug:
                _write_audit(cur, record_id, "__SYNC_CHECK__", None,
                             "no_change", sync_run_id, now)
            return

        prefix = "[VERIFY]" if verify else ("[DRY-RUN]" if dry_run else "")
        for col, (old_val, new_val) in changes.items():
            log.info("%s [%s] %-40s  %r -> %r", prefix, record_id, col, old_val, new_val)

        if verify:
            log.info(
                "[VERIFY] [%s] %d field(s) would change -- master table not updated",
                record_id, len(changes),
            )
            for col, (old_val, new_val) in changes.items():
                _write_audit(cur, record_id, col, old_val, new_val, sync_run_id, now)
            return

        if dry_run:
            return

        set_clause = ", ".join("`" + c + "` = %s" for c in changes)
        cur.execute(
            "UPDATE `{table}` SET {set_clause}, updated_at = %s WHERE id = %s".format(
                table=MASTER_TABLE, set_clause=set_clause,
            ),
            [v[1] for v in changes.values()] + [now, record_id],
        )
        for col, (old_val, new_val) in changes.items():
            _write_audit(cur, record_id, col, old_val, new_val, sync_run_id, now)


# ── Test-sheet mode ───────────────────────────────────────────────────────────
REQUIRED_COLUMNS = {"install_source", "user_id", "phone_number", "full_name",
                    "ph_no_entered_time", "ph_no_verified_time", "pan_verified_time",
                    "aadhaar_verified_time", "vkyc_started_time", "fd_booked_time"}

def run_test_sheet():
    """Download the sheet, validate columns, and print computed status for every row."""
    print("=" * 70)
    print("TEST-SHEET MODE  --  no database connection used")
    print("=" * 70)

    rows = fetch_sheet_rows()
    if not rows:
        print("Sheet is empty or could not be read.")
        return

    # Column validation
    actual_cols = set(rows[0].keys())
    missing = REQUIRED_COLUMNS - actual_cols
    if missing:
        print("\n[WARN] Missing expected columns: %s" % ", ".join(sorted(missing)))
    else:
        print("\n[OK] All required columns present (%d total columns)" % len(actual_cols))

    # Per-row computed status
    print("\n%-10s  %-22s  %-14s  %-12s  %-42s  %s" % (
        "ID", "Name", "lead_status", "fd_amount", "comments", "comments1 (latest ts)"
    ))
    print("-" * 134)

    skipped = 0
    for raw in rows:
        row = normalise(raw)
        if not row.get("install_source"):
            skipped += 1
            continue
        lead_status, comments = compute_lead_status(row)
        comments1             = latest_timestamp(row)
        fd_amount             = row.get("cc_threshold")
        print("%-10s  %-22s  %-14s  %-12s  %-42s  %s" % (
            str(row.get("install_source", "")),
            str(row.get("full_name", ""))[:22],
            lead_status or "",
            str(fd_amount) if fd_amount is not None else "-",
            (comments or "")[:42],
            comments1 or "",
        ))

    print("\nTotal rows: %d  |  Skipped (no install_source): %d" % (len(rows), skipped))
    print("=" * 70)


# ── Entry point ───────────────────────────────────────────────────────────────
def main():
    parser = argparse.ArgumentParser(
        description="Sync Google Sheet -> MySQL",
        formatter_class=argparse.RawTextHelpFormatter,
    )
    parser.add_argument(
        "--test-sheet",
        action="store_true",
        help="Download the sheet, validate columns, and print computed status per row.\n"
             "No database connection is made.",
    )
    parser.add_argument(
        "--verify",
        action="store_true",
        help="Print diffs and write audit log, but do NOT update the master table.",
    )
    parser.add_argument(
        "--dry-run",
        action="store_true",
        help="Print diffs only -- no writes to master table or audit log.",
    )
    parser.add_argument(
        "--debug",
        action="store_true",
        help="Enable DEBUG-level logging and write an audit entry for every row\n"
             "processed (including unchanged rows) for full sync traceability.",
    )
    args = parser.parse_args()

    if args.debug:
        log.setLevel(logging.DEBUG)
        log.debug("Debug logging enabled")

    if args.test_sheet:
        run_test_sheet()
        return

    sync_run_id = str(uuid.uuid4())
    mode = "verify" if args.verify else ("dry-run" if args.dry_run else "live")
    if args.debug:
        mode += "+debug"
    log.info("=== Sync run %s  mode=%s ===", sync_run_id, mode)

    rows = fetch_sheet_rows()

    conn = mysql.connector.connect(**DB_CONFIG)
    cur  = conn.cursor()

    ok = err = 0
    for raw in rows:
        row = normalise(raw)
        if not row.get("install_source"):
            log.warning(
                "Skipping row with missing install_source: user_id=%s",
                raw.get("user_id"),
            )
            continue
        try:
            lead_status, comments = compute_lead_status(row)
            comments1             = latest_timestamp(row)
            upsert(
                cur, row, lead_status, comments, comments1,
                sync_run_id, verify=args.verify, dry_run=args.dry_run,
                debug=args.debug,
            )
            if not args.dry_run:
                conn.commit()
            ok += 1
        except Exception as exc:
            if not args.dry_run:
                conn.rollback()
            log.error(
                "install_source=%s  error: %s",
                row.get("install_source"), exc, exc_info=True,
            )
            err += 1

    cur.close()
    conn.close()
    log.info("=== Done: %d processed, %d errors ===", ok, err)


if __name__ == "__main__":
    main()
