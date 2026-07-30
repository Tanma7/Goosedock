# Tender Deadline Validation Fix — Complete Summary

## Problem
Agencies/users could continue bidding on tenders even after the bid deadline passed. The issue was that:
1. **Deadline stored as DATE only** (not DATETIME) — no time component
2. **Date-only comparisons** — bidding allowed all day on deadline date
3. **No timezone support** — deadline calculations ignored IST timezone
4. **Frontend and backend misalignment** — only frontend checks, no backend blocks

## Solution Implemented

### 1. Database Migration
**File:** `db-migrations/007_deadline_to_datetime.sql`

- Adds new `deadline_datetime` DATETIME column to tenders table
- Migrates existing DATE deadlines to DATETIME (set to 23:59:59 on deadline date)
- Maintains backwards compatibility by keeping old `deadline` column
- Adds index on new column for query performance

**To Apply:**
```bash
mysql -u root goosedock < db-migrations/007_deadline_to_datetime.sql
```

### 2. Updated Helper Functions
**File:** `config/helpers.php`

New/updated functions with proper DATETIME + IST timezone support:
- `isTenderExpired($deadlineStr)` — check if deadline passed (NOW > DEADLINE)
- `isTenderActive($deadlineStr)` — check if deadline in future (NOW < DEADLINE)
- `isTenderDeadlineToday($deadlineStr)` — check if today is deadline date
- `secondsUntilDeadline($deadlineStr)` — get seconds remaining
- `daysUntilDeadline($deadlineStr)` — get days remaining
- `getDeadlineStatus($deadlineStr)` — get display label ("Deadline Passed", "Today", "N days left")
- `getDeadlineUrgencyClass($deadlineStr)` — get CSS class for styling
- `formatDeadlineDisplay($deadlineStr)` — format for display (e.g., "20 May 2026 · 11:59 PM")

All functions:
- Accept both DATETIME and DATE formats
- Use IST (Asia/Kolkata) timezone explicitly
- Handle null/invalid values safely
- Return timezone-aware comparisons

### 3. Bid Submission Block (Backend)
**Files Updated:**
- `agency/submit_bid.php` (line 22-25)
- `api/bids.php` (line 38-41 for accept_bid, line 125-128 for withdraw_bid)

**Changes:**
- Uses `deadline_datetime` with fallback to `deadline`
- Calls `isTenderExpired()` to prevent bidding after deadline
- Shows user-friendly "deadline passed" message
- Blocks even if frontend is bypassed or form manually submitted

### 4. Frontend "Bid Now" Button Disabled
**Files Updated:**
- `agency/browse_tenders.php` (line 37, 1074-1097)
- `agency/tender_detail.php` (line 19, 48, 737, 823-851)
- `client/view_bids.php` (line 145-401, 434-435)

**Changes:**
- Fetch `deadline_datetime` in all queries
- Show "Deadline Passed" status instead of bid button when expired
- Edit bid button disabled when deadline expired
- Deadline display includes time when available
- Acceptance window message shows correct deadline

### 5. Dashboard & Homepage Updates
**Files Updated:**
- `agency/dashboard.php` (line 51-69, 513-516, 562-565, 762-766, 819-821)
- `includes/public-left-rail.php` (line 15, 115-116)
- `index.php` (line 20)

**Changes:**
- Fetch `deadline_datetime` in tender queries
- Calculate days until deadline using helper functions
- Display deadline correctly with time component
- "Days left" badges show correct countdown

### 6. All Tender Queries Updated
**Pattern:** `SELECT ... deadline, deadline_datetime FROM tenders`

Updated pages:
- ✅ `agency/browse_tenders.php`
- ✅ `agency/tender_detail.php`
- ✅ `agency/dashboard.php`
- ✅ `agency/submit_bid.php` (implicit via SELECT *)
- ✅ `client/view_bids.php` (implicit via SELECT *)
- ✅ `api/bids.php` (implicit via SELECT *)
- ✅ `includes/public-left-rail.php`
- ✅ `index.php`

## Testing Checklist

### Backend Tests
- [ ] Run migration: `mysql -u root goosedock < db-migrations/007_deadline_to_datetime.sql`
- [ ] Check migration success: `SELECT id, deadline, deadline_datetime FROM tenders LIMIT 5;`
- [ ] Verify both columns exist and are populated

### Functional Tests — Bidding After Deadline
1. **Create test tender with deadline in past:**
   ```sql
   INSERT INTO tenders (..., deadline, deadline_datetime) 
   VALUES (..., '2026-05-19', '2026-05-19 23:59:59');
   ```

2. **Try to bid as agency:**
   - ❌ Should FAIL with "deadline passed" message
   - ❌ Bid button should show "Deadline Passed" on browse page
   - ❌ Submit button should be disabled on detail page

3. **Try API submission directly:**
   - `POST /api/bids.php` with expired tender_id
   - ❌ Should FAIL with backend validation error

### Functional Tests — Bidding Before Deadline
1. **Create test tender with deadline in future:**
   ```sql
   INSERT INTO tenders (..., deadline, deadline_datetime) 
   VALUES (..., '2026-05-25', '2026-05-25 23:59:59');
   ```

2. **Try to bid as agency:**
   - ✅ Should SUCCEED
   - ✅ Bid button should show on browse page
   - ✅ Submit button should be enabled on detail page
   - ✅ "Days left" counter should show correct number

3. **Edit existing bid before deadline:**
   - ✅ Should SUCCEED
   - ✅ "Edit Bid" button should be available

### Functional Tests — Client Bid Acceptance
1. **Try to accept bid BEFORE deadline:**
   - ❌ Should show "Acceptance opens in N days" message
   - ❌ Accept button should be disabled/locked

2. **After deadline passes:**
   - ✅ Message should disappear
   - ✅ Accept button should be enabled

### Display Tests
- [ ] Deadline shows correct date AND time (e.g., "20 May 2026 · 11:59 PM")
- [ ] Urgent badges show when <= 3 days left
- [ ] "Deadline Passed" status shows correctly
- [ ] No JavaScript errors in browser console

### Timezone Tests
- [ ] All deadline comparisons use IST (Asia/Kolkata)
- [ ] Config correctly sets timezone: `date_default_timezone_set('Asia/Kolkata');`
- [ ] Test from different timezones if possible (compare UTC vs IST logic)

## Backwards Compatibility
- ✅ Old `deadline` (DATE) column retained
- ✅ All helper functions accept both DATE and DATETIME
- ✅ New `deadline_datetime` is optional (NULL fallback to `deadline`)
- ✅ No breaking changes to existing APIs

## Performance Impact
- Added one new DATETIME column (small storage)
- Added index on `deadline_datetime` for query performance
- No significant query overhead (same number of joins/filters)

## Security Notes
- ✅ Backend validation blocks deadline bypass (even with frontend disabled)
- ✅ CSRF tokens verified on all bid submission endpoints
- ✅ User authorization checked (agency can only bid, client only accepts)
- ✅ No SQL injection vulnerabilities (prepared statements used)

## Future Improvements
1. Add specific time to tender creation form (currently defaults to end of day)
2. Send notification when deadline is 24 hours away
3. Admin interface to extend/modify deadlines
4. Audit log for bid submission attempts after deadline
5. Bulk bid expiration cleanup for old tenders

## Deployment Steps
1. Backup database
2. Apply migration: `mysql -u root goosedock < db-migrations/007_deadline_to_datetime.sql`
3. Deploy code changes (all PHP files updated)
4. Test critical paths (see Testing Checklist)
5. Monitor logs for errors
6. Announce to users: "Bidding deadline now strictly enforced with hourly precision"

## Files Modified
```
config/helpers.php                    — Helper function overhaul
db-migrations/007_deadline_to_datetime.sql — Database migration
agency/browse_tenders.php             — Query + deadline checks
agency/tender_detail.php              — Query + deadline display
agency/submit_bid.php                 — Deadline validation block
agency/dashboard.php                  — Query + deadline display
client/view_bids.php                  — Query + deadline checks
api/bids.php                          — Backend bid submission block
includes/public-left-rail.php         — Query + deadline calculations
index.php                             — Query + deadline inclusion
```

## Questions & Support
- If deadline column migration fails, check for NULL values in deadline column first
- If helpers not found, ensure `require_once __DIR__ . '/../config/helpers.php'` is called
- For timezone issues, verify `php.ini` has: `date.timezone = "Asia/Kolkata"`
