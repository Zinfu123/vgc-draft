# Dev end-to-end test run

A repeatable walkthrough of every main flow on Dev (https://dev.pillarbois.com), using the
Dev-only test coaches. Production is untouched: dev tools need `DEV_TOOLS_ENABLED=true` **and** a
non-production `APP_ENV`, the routes are not even registered otherwise, and email/password sign-up
(`POST /register`) is off everywhere unless `PASSWORD_REGISTRATION_ENABLED=true`.

## One-time setup on Dev

Set in the Laravel Cloud Dev environment:

```
DEV_TOOLS_ENABLED=true
DEV_TOOLS_TOKEN=<long random string>   # optional; without it only site admins can unlock /dev
```

Then open `/dev`, unlock (site admin, or paste the token), and create 8 test coaches.
Locally: `php artisan dev:test-users 8`.

## Switching coaches

* `/dev` lists test coaches with **Sign in as**.
* `/dev/login-as/{id}?redirect=/leagues/{league}/draft` switches and lands on a page in one step.
* A yellow banner on every page shows which test coach you are and links back to `/dev`.
* Only `@test.pillarbois.invalid` accounts can be signed into; real accounts are refused.

## Rules

* Always use a fresh league named `E2E <date> <scenario>`.
* Never add a Discord webhook to a test league. `/dev` helpers refuse leagues with a webhook unless
  you tick **Remove Discord webhooks**.

## Scenario checklist

Record pass/fail and any bug per step. Coach 01 is the commissioner; 02–08 are players.

### 1. League creation and registration
1. Coach 01: create a league (Round robin, open, 8 teams, Showdown names required, playoffs on).
2. Coach 02: join it through the UI with a team name and Showdown name.
3. `/dev`: **Add** 6 more test teams.
4. Coach 01: league admins page: make coach 02 a co-admin; drop and re-add a team.

### 2. Pool setup
1. Coach 01: Pokémon pool page: apply a template, edit a cost, delete and add a Pokémon.
2. Pool builder: paste a list, save. Check costs/tiers show on the draft board.

### 3. Draft
1. Draft settings: points, minimum picks, bans on (1 each), pick timer, draft date.
2. Draft order: reorder, lock a slot, randomize.
3. Coach 03: draft planner: build a plan, copy to wishlist, reorder wishlist.
4. Start draft. Ban phase: each coach bans once (or `/dev` **Autodraft** a few actions).
5. Picks: make 2 picks through the UI as the on-the-clock coaches; try picking out of turn and an
   unaffordable Pokémon (both must fail cleanly).
6. Timer: pause, resume, add time, force skip; revert last pick.
7. `/dev` **Autodraft** the rest; check the draft ends, recap shows, league moves to the free trade window.

### 4. Trades and free agency
1. Coach 02 proposes a 1-for-1 trade to coach 03; coach 03 accepts. Another is declined.
2. Free agency: drop a Pokémon for an undrafted one; check points and trade count.
3. Commissioner sets trade counts and a trade deadline.

### 5. Regular season and match reporting
1. Start the regular season; schedule shows every coach's sets.
2. Coach 02 reports a 2-1 set result; coach opponent confirms. Second set: dispute/reopen by admin.
3. Paste a team (pokepaste), submit replay links, check KOs and standings update.
4. Match chat message and a schedule request/accept.
5. Overdue matches page: extend one, forfeit one.

### 6. Match prep and tools
1. Match prep for an upcoming set: notes, opponent roster, share link opens signed out.
2. Team coverage planner and Pokédex pages load for a league roster.

### 7. Playoffs and wrap-up
1. Finalize the regular season, generate the bracket, record results through the final.
2. Roll back one result and re-record it. Close playoffs; winner and season wrap-up show.

### 8. Cleanup
Cancel the E2E league (or leave it Completed). Test coaches can be reused for the next run.
