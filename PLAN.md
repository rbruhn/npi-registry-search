# NPI Registry Search — plan

## Issues found

Problems found while building the app, in four groups: how the NPI Registry API behaves, how the official registry site works, where the official site's own search differs from the public API, and bugs caught during development. Each has a number, and later sections refer back to it, for example (A2).

### In the NPI Registry API

Each entry says what the API does, what a user would see if the app didn't account for it, and what the app does. **Handled** means the app was built around it from the start: nothing was broken. **Fixed** means the app showed wrong results until the fix.

**A1. Results past row 1,050 were missing; pages 22–24 repeated page 21. Fixed (Oct 31, 2026).**

*How the API pages.* Each request says how many rows to leave out from the start (`skip`) and how many to return after that (`limit`). To show 50 rows per page, each page skips every row on the pages before it: page 1 skips 0, page 2 skips 50, page 21 skips 1,000, page 22 skips 1,050.

*What the API does.* It never skips more than 1,000 rows. Ask it to skip 1,050, 1,100, 1,150 or even 5,000, and it quietly skips 1,000 instead, with no error. So, before the fix, pages 22, 23 and 24 each came back with rows 1,001–1,050 (page 21's rows), while the app labeled them 1,051–1,200, and the last 150 results of a large search could never be seen. Found Oct 31, 2026, with City: Orange.

*Which page sizes it affects.* Every size under 200. The API returns at most 200 rows per request and skips at most 1,000, so rows 1,001–1,200 can only come from one request: skip 1,000, limit 200. With a page size under 200, those rows span more than one page, and every page after the first of them has to skip past 1,000. Checked live for 50, 100 and 150:

| Per page | Last page should show | Its `skip` | What the API returns | Rows lost |
|---|---|---|---|---|
| 50 | page 24: 1,151–1,200 | 1,150 | Pages 22–24 all get 1,001–1,050 | 150 |
| 100 | page 12: 1,101–1,200 | 1,100 | Page 12 gets 1,001–1,100, the same as page 11 | 100 |
| 150 | page 8: 1,051–1,200 | 1,050 | Page 8 gets 1,001–1,150: 50 rows repeated from page 7, and 1,151–1,200 missing | 50 |
| 200 | page 6: 1,001–1,200 | 1,000 | Correct: the last page skips exactly 1,000 | 0 |

*Why the official site doesn't show it.* It doesn't use this API. It calls its own internal endpoint, which goes up to 2,100 results (S7).

*The fix.* The API won't start later than row 1,001, but from there it will return up to 200 rows. So a page that starts after row 1,001 asks for everything from row 1,001 to the end of that page, then drops the rows in front of its own.

Worked example, 50 per page, page 22 (rows 1,051–1,100):

1. **Where the page starts:** page 22 comes after 21 pages of 50, so 1,050 rows come before it.
2. **That's more than the API will skip,** so send skip 1,000. The API will start at row 1,001.
3. **Rows in front of the page:** between row 1,001 and the start of page 22 are 1,050 − 1,000 = 50 rows (1,001–1,050). They're page 21's rows.
4. **Ask for those 50 plus the page's own 50:** limit 100. The API returns rows 1,001–1,100.
5. **Drop the first 50 and show the rest:** rows 1,051–1,100, exactly page 22.

The same steps for every page that needs them:

| Per page | Page | Rows before it | Send skip | Rows to drop | Send limit | API returns | Drop | Show |
|---|---|---|---|---|---|---|---|---|
| 50 | 21 | 1,000 | 1,000 | 0 | 50 | 1,001–1,050 | nothing | 1,001–1,050 |
| 50 | 22 | 1,050 | 1,000 | 50 | 100 | 1,001–1,100 | 1,001–1,050 | 1,051–1,100 |
| 50 | 23 | 1,100 | 1,000 | 100 | 150 | 1,001–1,150 | 1,001–1,100 | 1,101–1,150 |
| 50 | 24 | 1,150 | 1,000 | 150 | 200 | 1,001–1,200 | 1,001–1,150 | 1,151–1,200 |
| 100 | 12 | 1,100 | 1,000 | 100 | 200 | 1,001–1,200 | 1,001–1,100 | 1,101–1,200 |
| 150 | 8 | 1,050 | 1,000 | 50 | 200 | 1,001–1,200 | 1,001–1,050 | 1,051–1,200 |

As a rule:
- **Rows before the page** = (page − 1) × page size.
- **Send skip** = the smaller of that and 1,000.
- **Rows to drop** = rows before the page − skip. It's 0 for every page that starts by row 1,001 (pages 1–21 at 50 per page), so those requests don't change at all.
- **Send limit** = rows to drop + page size.
- **Show** the response from position "rows to drop + 1" onward.

The last page always ends up asking for 200, the API's maximum, which is why no page size can go past 1,200. The rule doesn't depend on the page size, so a per-page choice wouldn't need its own paging logic. The code is described in "Paging past row 1,000" in step 1.

*Best guess at how CMS programmed it.* CMS's code isn't public, so this is inferred from how the API answers out-of-range values (checked live, Oct 31, 2026):

| Request | Answer |
|---|---|
| `limit=201` or `limit=500` | 200 rows, no error |
| `limit=0` | 10 rows (the default), no error |
| `skip=1001`, `skip=1050`, `skip=5000` | the rows for skip 1,000, no error |
| `limit=-5` or `limit=abc` | error 11, "Limit field must be numeric" |
| `skip=-10` or `skip=abc` | error 12, "Skip field must be numeric" |

That pattern fits code like this: check that each value is digits only (which is why a negative number is called "not numeric"), then pull each one inside its range instead of rejecting it:

```
if limit is not all digits: error 11
if skip is not all digits:  error 12
if limit == 0: limit = 10
limit = min(limit, 200)
skip  = min(skip, 1000)
```

The caps themselves make sense: deep paging is slow for a database, and CMS publishes a separate full download file for anyone who needs every record. The mistake is treating both caps the same way. Lowering `limit` is harmless: the caller gets fewer rows than it asked for and can see that from the count. Lowering `skip` is not: the caller gets *different* rows from the ones it asked for, with nothing in the response to show it. `skip` over 1,000 should be an error, the way a negative `skip` already is.

**A2. The JSON often lists the mailing address first, despite the docs. Handled.**
- **The API:** the API page's description of the JSON response says the first entry in each result's `addresses` array is the primary practice address. In the actual JSON, the mailing address came first in 631 of 884 real records (71%). The data is right (every address is labeled with its `address_purpose`); only that sentence about the order is wrong.
- **Users would see:** for about 7 in 10 providers, a mailing address (often a home or P.O. box) in the "Primary Practice Address" column.
- **The app:** picks each address by its label (`address_purpose`), never by position.

**A3. Labels secondary offices the same as the primary. Handled.**
- **The API:** entries in `practiceLocations` (secondary offices) are labeled `LOCATION`, like the primary.
- **Users would see:** a provider's secondary office shown as their primary practice address.
- **The app:** takes the primary only from `addresses`, and secondary offices only from `practiceLocations`.

**A4. Doesn't always list the primary specialty first. Handled.**
- **The API:** in 28 of 113 Florida hospital records, the taxonomy flagged `primary` came later in the list.
- **Users would see:** a secondary specialty in the "Primary Taxonomy" column for about 1 in 4 of those providers.
- **The app:** picks the one flagged `primary`.

**A5. Reports errors as a success. Handled.**
- **The API:** a rejected search returns HTTP 200 (success) with an `Errors` list and no results.
- **Users would see:** "No providers found" for a search CMS actually rejected (for example an unknown specialty), with no hint of what to change.
- **The app:** checks every response for `Errors` and shows each message next to the field it's about.

**A6. Doesn't say how many results there are. Handled.**
- **The API:** `result_count` is the number of rows on this page, not in the whole search.
- **Users would see:** no way to show "page 3 of 17" or "1,234 results".
- **The app:** Previous/Next paging; Next only after a full page; "No more results" if the next page turns out empty.

**A7. Rejects accented letters. Handled.**
- **The API:** names are stored without accents (MUNOZ), and a search containing one (Muñoz) is rejected.
- **Users would see:** an error for a correctly spelled name. The official site shows nothing found.
- **The app:** converts accented letters first (Muñoz is searched as Munoz).

**A8. Treats an unknown state as a real one. Handled.**
- **The API:** state `XX` returns 0 results and no error.
- **Users would see:** "No providers found" for a typo in an edited or shared link, as if the search were real.
- **The app:** accepts only real state codes.

**A9. Sends `"--"` for empty values, and leaves fields out. Handled.**
- **The API:** some empty values come back as `"--"`; any field may be missing.
- **Users would see:** names like "JOHN SAMPLE --", or an error page when a record lacks a field.
- **The app:** treats `"--"` as empty and never assumes a field is there.

**A10. `identifiers` was empty in every record checked. Handled: shown only when present.**
- **The API:** the API page documents up to 50 "Other Identifiers" per provider, such as a Medicaid number, each with the number (`identifier`), a type code (`code`) and its description (`desc`), a `state` and an `issuer`. But in about 5,600 records from 30 searches (Oct 30–31, 2026), not one had any. The searches covered individuals and organizations in at least 18 states and Puerto Rico; hospitals, suppliers, ambulance services, labs, pharmacies and nursing; and 1,265 providers enumerated in the 2000s, the ones most likely to carry old identifiers. That's strong evidence CMS no longer publishes them, but it's a sample: it can't prove no record has any.
- **Users would see:** an empty "Other Identifiers" table on every provider, as the official provider page shows. Or, if the app left the section out entirely, nothing at all for the rare record that does have them.
- **The app:** shows an "Other identifiers" table only when a record has at least one, built from the documented fields, and hides it otherwise like every other empty section. Its tests use hand-made records, since no real example exists to copy.

**A11. Matches addresses the results don't show. Handled.**
- **The API:** city, state and ZIP also match a provider's mailing address and secondary offices, not just the primary practice address.
- **Users would see:** a Tallahassee search listing a provider whose address says Crawfordville, which looks like a wrong result.
- **The app:** adds a note under the address: "Matched on mailing address: TALLAHASSEE, FL …".

**A12. Includes nicknames in first-name searches. Handled.**
- **The API:** "Robert" also finds Rob, Bob and Bobby, unless told not to.
- **Users would see:** people named Bob in a search for Robert (Robert Smith in Florida: 21 results with nicknames, 19 without).
- **The app:** checking "Exact matches only" turns nicknames off, and also makes every text field match in full (see "Why one Exact matches only box"). It replaced an "Exact first name" checkbox that only turned nicknames off.

**A13. Name fields only search individuals. Handled.**
- **The API:** first and last name never match an organization.
- **Users would see:** pharmacies and hospices in city or specialty results, but no way to look one up by name with the spec's fields.
- **The app:** an Organization name filter under More filters.

**A14. Rejects some combinations. Handled.**
- **The API:** state, provider type or address type alone is rejected (errors 07, 09, 10), and so is a person's name with an organization's (error 13).
- **Users would see:** CMS's wording ("Cannot mix type 1 and type 2 search criteria") after a wasted request.
- **The app:** checks before sending, with a plain message on the field to change.

**A15. Limits queries per hour. Handled.**
- **The API:** CMS limits queries per hour and doesn't publish the number.
- **Users would see:** "busy" errors if every Previous, refresh or expanded row asked CMS again.
- **The app:** caches results for an hour, doesn't retry when CMS is busy, and shows a friendly message if it is.

**A16. Stops at 1,200 results. By design.**
- **The API:** at most 200 rows per request after skipping at most 1,000, so 1,200 per search.
- **Users would see:** a search with more matches can't show the rest; they need to narrow it.
- **The app:** page 24 says "(maximum 1,200)". The official site goes further only because it uses its internal endpoint (S7); the spec's 1,200 matches the public API.

### On the official registry site (https://npiregistry.cms.hhs.gov/search)

| # | Issue | What the app does instead |
|---|---|---|
| S1 | **Paging:** the first click on More repeats results 1–100, and each click jumps to the top. A Back button goes back 100 results. | Previous and Next from a page number, with no repeats. |
| S2 | **The search isn't in the URL:** refresh, Back, a bookmark or a shared link brings back an empty form. | The criteria and page are in the results URL. |
| S3 | **The matched address isn't shown** (a Tallahassee search lists a provider in Crawfordville), the visible side of A11. | The match note. |
| S4 | **The provider page can't be embedded** (`X-Frame-Options: SAMEORIGIN`). | Details open under the row, with a link to the official page. |
| S5 | **The "Exact match" checkbox was misread at first.** It does apply to every field (see D2): unchecked, the site's default, last name, organization name, city and ZIP match by their start, and first names match similar names and nicknames; checked, every field must match in full, with no nicknames. Every term is required either way. The app's first "Exact first name" only covered the nicknames. | An "Exact matches only" checkbox that works the same way (D2), unchecked by default like the official site's, with the same results (D2, D3). |
| S6 | **Empty sections show as blank tables.** | Empty sections are hidden. |
| S7 | **It doesn't use the public API.** Its JavaScript posts to an internal, undocumented endpoint (`/RegistryBack/search`), 100 rows at a time, up to 2,100. That's why it has no 1,200 limit and doesn't repeat rows past 1,000 (A1). | Not a fault of the site, but it explains why it behaves differently. The app stays on the documented public API; each difference found is listed under D1–D6 below. |

### The official site's search versus the public API

The official site doesn't use the public API (S7): its search posts to an internal endpoint, `/RegistryBack/search`, which can do some things the public API can't. Each difference found is listed here, with how the app handles it, so a difference between the two sites' results can be explained.

| # | Difference | Effect on results | The app | Status |
|---|---|---|---|---|
| D1 | **Results per search:** the internal endpoint goes to 2,100; the public API stops at 1,200 (`skip` 1,000 + `limit` 200). | A large search shows 900 more results on the official site. | Stops at 1,200 and says "(maximum 1,200)" on the last page (A16). | By design |
| D2 | **Exact matching:** the internal endpoint has one `exactMatch` on/off flag. The public API has no such flag, but gets the same results from two of its own options: a trailing `*` (starts with) and `use_first_name_alias` (similar names and nicknames). | None: checked Oct 31, 2026, the public API returned the official results NPI for NPI. KYLIE + City Orange: 14 with Exact off (`KYLIE` + `Orange*`), 6 with Exact on. Adding taxonomy Behavior: 8 and 5. ROBERT + SMITH + FL: 21 with Exact off (`ROBERT` + `SMITH*`, BOBBYs included), 19 with Exact on. | "Exact matches only", unchecked by default: unchecked adds `*` to last name, organization name, city and a 5-digit ZIP and sends the first name as typed; checked sends everything as typed with nicknames off. Checked after it was built: the app's own search returned the official results for all six searches above, the same providers in the same order. | Matched |
| D3 | **Matching by the start of a value:** with Exact off, the internal endpoint matches last name, organization name, city and ZIP by their start by default. The public API matches them whole unless the value ends in `*`. First names behave the same in both: sent as typed, the public API's similar-name matching (`use_first_name_alias`, on by default) finds what the official site finds (ROB finds ROBERT and BOBBY; KYLI finds KYLIE). An earlier version of this row said the public API couldn't match the official site on first names; that was wrong (B6). | Without a `*`, the public API finds fewer than the official site's default. Checked Oct 31, 2026, as typed vs with `*`, official site in brackets: last name SMIT 0 vs 2 [2]; organization WALGREEN 0 vs 11 [11]; city Orange (KYLIE) 6 vs 14 [14]; city Tallahass 0 vs 2 [2]. | Unless the search is exact, adds `*` to last name, organization name, city and a 5-digit ZIP, and sends the first name as typed. | Matched |
| D4 | **Page size:** the internal endpoint returns 100 per page; the public API up to 200 per request. | Different page breaks, same results. | 50 per page by default, with 100, 150 or 200 to choose from. | By design |
| D5 | **Result order:** the same. | None: the KYLIE + Orange results came back in the same order from both, sorted by last name. | Shows results in the order CMS sends them. | No difference |
| D6 | **A taxonomy description that matches no specialty:** the internal endpoint returns no results and no error. The public API returns error 14, "No taxonomy codes found with entered description". | Nothing found either way, but the official site shows an empty list with no reason, while the app says why. Checked Oct 31, 2026, with "nosuchspecialtyxyz": 0 results from the official site, error 14 from the public API. | Shows "No specialty matches that description." with Modify search (A5, step 1). | By design |

**Checked on the deployed app** (Laravel Cloud, Oct 31, 2026), against the official site's own search: KYLIE + Orange (14 and 6), ROBERT + SMITH + FL (21 and 19, Exact off and on), and City Orange rows 1–100 and 1,001–1,200. Every one returned the same providers in the same order.

### Bugs caught during development

**B1. Pages 22–24 repeated page 21. Fixed.**
- **What happened:** the app asked the API to skip 1,050, 1,100 and 1,150 rows, assuming it would. The API skips at most 1,000 (A1).
- **How it was caught:** checking the live API's limits on Oct 31, 2026, then confirmed in the browser with City: Orange. The tests missed it because the fake CMS in the tests returns the same rows whatever `skip` it's sent.
- **The fix:** see A1. The tests now use a fake CMS that caps `skip` and `limit` like the real one (`fakeCmsWithRows()` in `tests/Pest.php`), so a page that asks for the wrong rows gets the wrong rows.

**B2. Converting accents also deleted null bytes. Fixed.**
- **What happened:** the first version ran Laravel's `Str::ascii()` on the whole value. Besides turning Muñoz into Munoz, it silently deleted control characters such as null bytes, so attack input was cleaned up and searched instead of rejected.
- **How it was caught:** a hostile-values test failed.
- **The fix:** only accented and other non-ASCII characters are converted. Control characters reach validation and are rejected.

**B3. The name rule could have been loosened without a test failing. Fixed.**
- **What happened:** no test used `!`, so a change to the name rule's list of allowed characters could have let it through unnoticed.
- **How it was caught:** mutation testing.
- **The fix:** `smith!` was added to the hostile-values tests. Smaller gaps found the same way are listed under Testing.

**B4. The exact checkbox did only part of what the official one does. Fixed.**
- **What happened:** the app's "Exact first name" only turned first-name nicknames off. The official site's checkbox decides, for every text field, whether it must match in full or only by its start, so the app's results matched the official site with Exact checked, not its default.
- **How it was caught:** comparing the official site's results with the app's (KYLIE + City Orange: 14 there by default, 6 in the app), then testing partial values (KYLI, SMIT, WALGREEN, Tallahass) against the official site's own search with Exact on and off.
- **The fix:** "Exact matches only" (D2), unchecked by default like the official site's. Its results now match the official site's in both modes (after B6).

**B5. A sample was stated as a fact. Fixed.**
- **What happened:** PLAN.md said `identifiers` is always empty, from 2,069 records in ten searches, and the app left the field out on that basis.
- **How it was caught:** questioning the claim.
- **The fix:** about 5,600 records from 30 searches checked, aimed at the likeliest providers; A10 now says it's a sample, not proof; and the details panel shows other identifiers when a record has them.

**B6. A `*` on the first name switched nicknames off. Fixed.**
- **What happened:** with Exact matches only unchecked, the app added `*` to the first name as well as the other text fields. The public API ignores nicknames on a first name that ends in `*`, so ROBERT + SMITH + FL found 19 instead of the official site's 21, missing the 2 BOBBYs. PLAN.md first called that a difference between the two APIs (D3), which was wrong.
- **How it was caught:** asking what the public API returns for just "Robert". Sent as typed, with nicknames on, the API matches similar names and nicknames on its own: ROB, ROBE, ROBERT, ROBERTO and BOB all found the same 21, and KYLI found the KYLIEs.
- **The fix:** the first name is sent as typed; only last name, organization name, city and ZIP get the `*`. All six comparison searches now return the official site's results, in the same order.

Laravel 13, Livewire 4, Tailwind 4, Pest 5. A search page (`/`) and a results page (`/results`) for the CMS NPI Registry, laid out like the official registry's search and results pages.

**Why this stack:** BetterRX's own stack is Laravel and Livewire, and the spec gives a bonus for a Laravel backend. Livewire keeps every call to the NPI API on the server, which the spec requires, without building a separate JSON API for a JavaScript front end. Pest is the test runner I use day to day.

## What the app does, start to finish

1. On `/`, the user fills in the search form and presses Search.
   - Required by the spec: first name, last name, NPI number, taxonomy description, city, state, ZIP.
   - Extra filters: **Provider type** (Any / Individual / Organization), **Organization name**, **Address type** (Any / Primary practice location / Secondary practice location / Any practice location / Mailing), and an **Exact matches only** checkbox, shown with the page size.
   - **Why the extras:** each one fixes a real gap found in the API docs or live testing, and the official CMS search form offers the same kinds of filters (see "What the official registry does" below):
     - **Organization name** (A13): first and last name only search individuals, so without it there is no way to find a pharmacy or hospice by name.
     - **Exact matches only** (D2, A12): like the official site's checkbox. Unchecked, last name, organization name, city and ZIP match by their start, and first names match similar names and nicknames; checked, they must match in full, with no nicknames.
     - **Address type** (A11): city, state and ZIP match mailing and secondary addresses by default, which explains results that seem to be in the wrong city.
     - **Provider type:** city and taxonomy searches return people and organizations mixed together. This lets the user keep only organizations (e.g. pharmacies) or only individuals (e.g. pharmacists). Example: Tallahassee + "pharm" returned 70 organizations and 28 individuals.
   - **Results per page:** 50 (the default), 100, 150 or 200, chosen on the form next to Search. See "Why the page size is chosen on the form". 
2. Livewire validates the form on the server. If it's valid, the browser goes to `/results?…criteria…`, for example `/results?last_name=smith&city=quincy&state=FL`. The form is no longer on screen.
3. The results page reads the criteria from the URL, validates them again, and calls `NpiRegistry::search()`. The service sends one GET to `https://npiregistry.cms.hhs.gov/api/?version=2.1` with only whitelisted parameters, `limit=50` and `skip=(page - 1) × 50`. Past row 1,000 that formula breaks, because CMS caps `skip` at 1,000 (A1); see "Paging past row 1,000" in step 1.
4. Each result is mapped to a `Provider` object (NPI, type, display name, primary taxonomy, all addresses, phone).
5. The results page shows a one-line summary of the search ("Last name: smith · City: Quincy · State: FL") with **Modify search** (back to the form, filled in) and **New search** (an empty form). Below that, a page of results (50 by default) with a "Results 51 – 100" heading and **Previous** / **Next** buttons. Next appears only when the current page came back full and it isn't the last page. The last page holds results up to 1,200, the API's maximum (A16): page 24 at 50 per page.
6. Clicking a provider's NPI expands a full-width details panel directly under that row, laid out like the official provider page, with a link to the official `provider-view/{npi}` page. Clicking again, or a Close button, collapses it, and the user is still in the same place in the results. Several rows can be open at once.
7. The criteria and page number are kept in the results URL (`/results?last_name=smith&city=quincy&state=FL&page=3`).
   - **Why:** refresh, the browser back button and a shared link all bring back the same page of the same search.

### Why the search goes in the URL

The official registry keeps the search out of the URL (S2): refreshing `/results` sends you back to an empty form. The app puts the criteria and page in the URL on purpose.

- **Refresh doesn't lose the search.** On the official site, an accidental refresh throws it away.
- **Back and Forward work** between pages, and between the results and the form.
- **Bookmarks and sharing:** a nurse can send a coworker a link to the exact list they're looking at.
- **Support escalations:** a customer who reports "the search shows the wrong thing" can send the URL, and an engineer sees exactly what they saw, without asking what they typed.

Costs, and how they're handled:
- **The search is visible and recorded** in browser history, server access logs, and anywhere the link is pasted. That's acceptable here because NPI data is public information about providers, not patients.
- **Anyone can edit the URL,** so the results page validates it exactly like a form submission (see "Editing a results URL by hand").
- **Long URLs** when many filters are used. Cosmetic only.

**When this would be the wrong choice:** if a search involved patient data, such as a patient's name, date of birth or medical record number, it must **not** go in the URL. URLs end up in logs, history and shared links, so that would leak protected health information (PHI). That search would be sent as a POST body and kept out of the address bar, the way the official site does it.

### Why separate search and results pages

- **The form is tall:** seven spec fields plus the extra filters. With the form above the results, the results would start far down the page and every page change would scroll past it.
- **The URL always describes what's on screen:** there is no form on the results page, so there's no "edited the form but didn't press Search" state that could leave the URL and the results out of step.
- **Each URL means one thing:** `/` is the form, and `/results?…` is one page of one search. The browser's Back button does the right thing on its own: from page 3 to page 2, and from page 1 to the form.
- **Two small Livewire components** instead of one that switches modes, which is simpler to build and test.
- **Same structure as the official registry,** which also has a search page and a `/results` page, so its users will recognize it. The difference is that its `/results` URL carries nothing (see below), and the app's carries the whole search.
- **Why the form is at `/` and not `/search` like the official site:** one fewer route and no redirect, and the address people type or bookmark is the search page itself. Copying the official paths exactly added nothing.
- **Cost:** refining a search takes one more click (Modify search). The form comes back filled in, so it's quick.

### Editing a results URL by hand

Changing a value in the address bar and pressing Enter is a full page load, the same as opening a bookmark or a shared link. The app can't tell them apart and doesn't need to: all of them are a search described by a URL.

- Only the known search fields are read. Any other parameter is ignored.
- The criteria are validated with the same rules as the form.
  - **Valid:** run that search (from cache, or one call to CMS) and show the page from the URL, clamped to 1 through the last page for the page size (24 at 50 per page). If the page is past the end, show "No more results" with a link to page 1.
  - **Invalid:** show the validation errors with a **Modify search** link that opens the form filled in with those values. No call to CMS.
- If someone changes the city but leaves `page=3`, they get page 3 of the new search. The "Results 101 – 150" heading makes that clear, and it's what the URL asked for.

### Why Previous/Next paging and not "Load more"

The spec allows either. The first plan was Load more (append the next 50 rows), then it changed:

- **Livewire state:** Livewire sends a component's public properties to the browser and back on every request. Appending would mean carrying up to 1,200 providers back and forth on every click, including expanding a provider. With paging, the state is just the criteria and a page number, and the 50 rows are rebuilt on the server from the cache.
- **The official registry replaces rows too**, but its paging is weak (see below). Previous/Next with the page in the URL is that same model done properly.
- **Shareable and refresh-safe:** a page number in the URL can be bookmarked and restored, while an appended list can't.
- **Small pages:** only 50 rows are ever on screen, so the page stays fast on any device.
- **Why not numbered pages ("3 of 17")?** The API doesn't return a total count (A6). `result_count` is only the number of rows on the current page. Finding the total would mean fetching all six API pages for every search, which would waste the hourly rate limit.

### Why the page size is chosen on the form

The spec asks for "50 results or less" by default, so 50 stays the default, and the user can choose 100, 150 or 200 instead.

- **On the form, not the results page.** The API never says how many results a search has (A6), so on the results page nothing would tell the user whether a bigger page would help. On the form it's chosen with the search, like Address type.
- **Why these sizes:** 200 is the most the API returns per request. Each choice divides 1,200 evenly, so every size ends exactly at the 1,200 maximum (A16): 24 pages of 50, 12 of 100, 8 of 150, 6 of 200.
- **It depends on the fix for A1.** Every size under 200 has pages past row 1,000 (page 22 at 50, page 12 at 100, page 8 at 150), and they're all fetched the same way: skip 1,000 and a larger limit.
- **In the results URL as `per_page`,** and left out when it's 50, so a default search has the same URL and cache key whether or not 50 was picked. It's validated against the list like State; any other value is an error, not a guess.
- **Not sent to CMS.** It isn't an API parameter; the service turns it into `limit` and `skip`.
- **Its own cache entries.** Page 1 at 100 per page holds different rows than page 1 at 50, so the page size is part of the cache key.
- **Changing it is a new search** from the form, starting on page 1: "page 3" means different rows at a different size.

### Why one "Exact matches only" box

Built Oct 31, 2026. It replaced the "Exact first name" checkbox.

- **What the official site's checkbox really does** (S5, D2), checked against its own search on Oct 31, 2026: every term on the form is always required. Unchecked (its default), last name, organization name, city and ZIP each match by their start (SMIT finds SMITH, WALGREEN finds WALGREEN CO, Orange finds Orange Park), and first names match similar names and nicknames (KYLI finds KYLIE; ROB finds ROBERT and BOBBY). Checked, every one of them must match in full, with no nicknames.
- **The app does the same with the public API's own options,** so results match the official site's NPI for NPI (D2, D3):
  - **Unchecked (the default, like the official site):** before searching, `*` is added to last name, organization name and city, and to a 5-digit ZIP. The first name is sent as typed, with nicknames on (the API's default), because the API's similar-name matching already finds what the official site finds, and a `*` would switch it off (B6).
  - **Checked:** values are sent as typed, and with a first name, `use_first_name_alias=False` turns nicknames off.
- **What isn't changed:**
  - A value that already ends in `*` (the user's own wildcard) is left as is.
  - A value shorter than 2 characters is sent as typed: the API only allows `*` after at least 2 characters.
  - A ZIP+4 is sent as typed: it's already a whole ZIP.
  - Taxonomy always matches part of a description, in both modes, as the API does.
  - NPI, state, provider type and address type are codes or numbers, so they're always exact.
- **Why one box, not two** ("whole values" and "no nicknames"): it means the same as the official site's box, so it's easier to explain to users and to compare results. Two boxes would also add a combination that can't work: the API ignores nicknames on a first name that ends in `*`.
- **In the URL as `exact=1`,** like the other fields, and validated the same way: `1` or nothing. It's a setting, not something to search by, so it can't be the only field.
- **The `*` is added only when the request is built** (`SearchCriteria::toQuery()`), never to the URL or the form: the user sees what they typed, and Modify search gives it back unchanged. The cache key comes from the query, so each mode has its own cache entries.
- **The match note follows the mode:** unchecked, a search for Orange counts as matching an address in Orange Park, since CMS matched it that way.
- **Shown in the summary** as "Matching: Exact matches only" when checked, instead of "(exact)" after the first name.

### Why expandable rows for provider details

The spec allows a modal, a back button, split view, or another solution, and allows either formatting the details in the app or using `https://npiregistry.cms.hhs.gov/provider-view/{npi}`.

- **Why not embed the official page** (S4): CMS sends `X-Frame-Options: SAMEORIGIN`, so browsers refuse to show it inside another site. "Using the URL" can only mean sending the user off to the CMS site, which is the weakest way to "return to the search results easily". The app still links to it, opening in a new tab.
- **Why the app formats the details itself, at no extra cost:** every search result already contains the provider's whole record (all addresses, taxonomies, other names, endpoints). The details are already in the cached page, so expanding a row makes no request to CMS.
- **Why expandable rows over the alternatives:**
  - **Modal:** the details are long (several addresses, taxonomy table, other names, endpoints), which makes a cramped scrolling box, especially on a phone.
  - **Separate page:** going back re-renders the results, and the "Back to results" link lands at the top of the results rather than on the row.
  - **Split view:** has to collapse to one column on a phone anyway, and is the most work.
  - **Expandable row:** the details open where the user clicked, closing them leaves the user exactly where they were, several providers can be open side by side to compare, and on phones it's a card that expands.

## What the official registry does (https://npiregistry.cms.hhs.gov/search, checked Oct 30, 2026)

- **Form:**
  - NPI Type (Any / Individual / Organization).
  - Name fields grouped "for individuals" (first, last) and "for organizations" (organization name, authorized official first and last).
  - City, State, Country, Postal Code.
  - Address Type (Any / Primary Location / Secondary Location).
  - An "Exact Matches only" checkbox.
- **Results:** a table of NPI, Name, NPI Type icon, Primary Practice Address, Phone and Primary Taxonomy, 100 rows at a time, with a "Results: 1 – 100" heading. It goes up to 2,100 results, past the public API's 1,200, because it doesn't use the public API (S7).
- **Weaknesses the app avoids:**
  - **The matched address isn't shown** (S3, A11): the table always shows the primary practice address, which is correct, but it isn't always the address that matched the search. A Tallahassee search lists a pharmacist whose row says Crawfordville, because she matched on her Tallahassee mailing address, which the table doesn't show. The app keeps the primary practice address in that column and adds a note when the match was on another address (see Provider below).
  - **Paging** (S1, S2):
    - The **More** button replaces the rows and jumps to the top of the page.
    - The first click repeats results 1–100; it takes a second click to get 101–200.
    - A **Back** button goes back 100 results. An earlier version of this plan said there was no Previous button; that was wrong (checked Nov 3, 2026).
    - The site is a single-page app: the browser loads `/search` once, and its JavaScript does the rest. It has two URLs, but `/results` is never requested from the server. The network log shows only `GET /search`, then a `POST /RegistryBack/search` for the search and another for the More click, while the JavaScript changes the address bar to `/results` itself.
    - **Its backend isn't the public API** (S7, checked Oct 31, 2026, by reading the site's JavaScript). It posts to `/RegistryBack/search`, an internal endpoint with no documentation, asking for 101 rows to know whether there's a next page, showing 100, and turning More off at row 2,100. The public API the app uses stops at 1,200 (A16). The app doesn't call `/RegistryBack/`: it isn't offered for outside use and could change or block other callers without notice, and the spec's 1,200 limit matches the public API.
    - The `/results` URL carries no criteria or page. Loading it directly (refresh, bookmark, or a shared link) redirects to `/search` with an empty form, so the search is lost.
    - The app pages from a server-side page number (no repeat) and keeps the criteria and page in the URL.
- **Provider page** (`/provider-view/{npi}`; checked one organization and one individual):
  - Header: name with prefix (e.g. "Mr." before an individual's name). Sex for individuals; "Organization Subpart" for organizations.
  - Summary: NPI, Last Updated, Certification Date.
  - Details: Enumeration Date, NPI Type, Sole Proprietor (individuals), Status.
  - Authorized Official (organizations): name, title, phone.
  - Mailing Address and Primary Practice Address, each with phone, fax and a "View Map" link, then Secondary Practice Address(es).
  - Health Information Exchange (endpoints table), Other Identifiers (empty in every record checked, see A10), and Taxonomy (primary yes/no, code + description, state, license number).
  - The same "not licensed or credentialed" note.
  - Empty sections are shown as blank tables. The app hides them instead (S6).
  - The page can't be embedded in another site (`X-Frame-Options: SAMEORIGIN`).
- **Rate limit** (A15): "NPPES has limited the amount of NPI Registry queries that can be completed per hour." **Why it matters:** caching is required, not optional, and a rate-limit error needs a friendly message.

## API facts this design depends on

Source: https://npiregistry.cms.hhs.gov/api-page, plus live calls on Oct 30, 2026.

**Paging**
- `limit` is 1–200 (default 10). `skip` goes up to 1,000. So any search tops out at 1,200 records, which is why the spec says 1,200 (A16).
- **A `skip` over 1,000 isn't rejected; it's treated as 1,000** (A1). Checked Oct 31, 2026, with Florida pharmacists and with City: Orange: skip 1,000, 1,001, 1,050, 1,150 and 5,000 all returned the rows for skip 1,000. The way to reach rows 1,001–1,200 is skip 1,000 with a larger limit: skip 1,000 / limit 200 returned 200 distinct rows, its first 50 identical to skip 1,000 / limit 50.
- **A `limit` over 200 isn't rejected either; it's treated as 200,** and `limit=0` gives the default of 10. Negative or non-numeric values are rejected (errors 11 and 12, "must be numeric").
- **The order is the same whatever the `limit`.** The same request twice gave the same order, and skip 950 / limit 100 equaled skip 950 / limit 50 followed by skip 1,000 / limit 50. The fix for A1 depends on this.
- `result_count` is the number of results **on this page**, not a total (A6).

**Errors**
- Errors come back as HTTP 200 with an `Errors` array (A5), and one response can hold several. Each error has a `description`, the `field` it's about (the API's parameter name) and a `number`. Seen on Oct 30, 2026:
  - 03 (`last_name`, etc.): "Wildcards require at least two leading characters"
  - 05 (`last_name`, etc.): "Field contains special character(s) or wrong number of characters"
  - 06 (`number`): "NPI must be 10 digits"
  - 07 (`state`): "Field state requires additional search criteria"
  - 09 (`enumeration_type`): "Enumeration_type requires additional search criteria"
  - 10 (`address_purpose`): "Address_purpose requires additional search criteria"
  - 11 (`limit`): "Limit field must be numeric" (also for a negative number)
  - 12 (`skip`): "Skip field must be numeric" (also for a negative number)
  - 13 (`generic`): "Cannot mix type 1 and type 2 search criteria"
  - 14 (`taxonomy_description`): "No taxonomy codes found with entered description"
  - 17 (`version`): "Unsupported Version"

**Provider types**
- `enumeration_type` NPI-1 is an individual (name in `first_name`, `last_name`, `middle_name`, `credential`). NPI-2 is an organization (name in `organization_name`).
- `first_name` and `last_name` only search individuals. `organization_name` only searches organizations, and matches all of an organization's names (legal, DBA, former, other), so a result can show a different name than the one typed.
- Mixing individual and organization criteria is error 13 (A14): org name with first/last name, Individual with org name, Organization with first/last name.

**Names**
- Names are exact matches unless they end in `*` after at least 2 characters (`smi*`).
- Allowed special characters: `& ' : , / - ( ) . # " ;`. Organization name also allows `@`.
- Accented letters are rejected (A7, "Field contains special character(s)"), and names are stored without them: MUNOZ and PENA, not MUÑOZ and PEÑA. A user typing Muñoz finds nothing on the official site.
  - **What the app does:** converts accented letters before searching, so Muñoz is searched as Munoz. A curly apostrophe (O’Conner, common from phones) becomes a straight one.
  - **Why only non-ASCII characters are converted** (B2): converting the whole value would also silently strip control characters such as null bytes. Those are left for validation to reject, so attack input is refused rather than quietly cleaned.
- `use_first_name_alias` defaults to True (A12): "Robert" also finds Rob, Bob, Bobby. False means exact first names only (Robert Smith, FL: 21 results with aliases, 19 without). The docs say it doesn't apply to wildcard searches.

**Addresses**
- Each result's `addresses` holds the primary practice location (`address_purpose` LOCATION) and the mailing address (MAILING). Every other practice location is in `practiceLocations`.
  - **The documented order is wrong (A2).** The API page's description of the JSON response says the first entry in the `addresses` array is always the primary practice location. In the actual JSON it usually isn't. The search results and the data are correct (every address is labeled with its `address_purpose`); only that sentence about the order is wrong. A Tallahassee pharmacist's record lists MAILING first, and it's the common case, not a rare one. Counted on Oct 30, 2026 across 884 records from five searches (up to 200 each):

    | Search | Records | MAILING first | LOCATION first |
    |---|---|---|---|
    | Pharmacists, Tallahassee FL | 200 | 161 (81%) | 39 |
    | Hospice, Texas | 200 | 145 (73%) | 55 |
    | Last name Smith, New York | 200 | 137 (69%) | 63 |
    | Walgreen* organizations, California | 200 | 144 (72%) | 56 |
    | Physicians, ZIP 10001 | 84 | 44 (52%) | 40 |
    | **Total** | **884** | **631 (71%)** | **253** |

    **The search doesn't cause it.** A natural guess is that the API lists the address that matched first. It doesn't: Tallahassee pharmacists come back 161 / 162 / 160 mailing-first with no `address_purpose`, with `PRIMARY` and with `MAILING`; a search with no address fields at all (John Smith) is still 154 of 200 mailing-first; and Walgreen* nationwide, also with no address fields, goes the other way (149 of 200 practice-first). The order belongs to each provider's record, not to the search.

    The order is mixed in every search, for individuals and organizations alike, so neither "the first one" nor "the second one" is reliable. Code that trusted the documented order would show the mailing address as the practice address for about 7 in 10 providers. **Why it matters:** the code picks addresses by `address_purpose`, never by position.
  - Example of the matched-address problem: that same provider came back in a Tallahassee search because her **mailing** address is in Tallahassee. Her primary practice address is in Crawfordville, which is all the official site shows in its results table.
- Without `address_purpose`, city/state/ZIP match the mailing address **or any** practice location (A11). In one search of Tallahassee pharmacists with `SECONDARY`, all 11 results matched only on a secondary location.
- `address_purpose` values: `LOCATION` (any practice location), `PRIMARY`, `SECONDARY`, `MAILING`.
- A 5-digit ZIP matches ZIP+4. ZIP allows a trailing wildcard after 2 characters (`323*`).
- City allows the same special characters as names. `APO` or `FPO` searches military addresses.

**Criteria rules**
- State, provider type and address type are not enough on their own, alone or together (A14). At least one other field is needed.
- The codes are case-insensitive (`fl`, `npi-1` and `primary` work). An unknown state such as `XX` returns 0 results without an error (A8).
- Taxonomy description matches part of a description ("pharm" finds pharmacists and pharmacies), even a single letter, with or without `*`.
- The API matches taxonomy text against the official taxonomy list first. Text that matches no taxonomy gets the error "No taxonomy codes found with entered description" (it's a "no such specialty" answer, not a mistake in the app's form). The same characters as in names are rejected with "Field contains special character(s)".

**Data**
- Each search result is the provider's complete record: `basic`, `addresses`, `practiceLocations`, `taxonomies` (with `code`, `desc`, `state`, `license`, `primary`), `identifiers`, `other_names`, `endpoints`.
- **`identifiers` was empty in every record checked** (A10). Checked Oct 30, 2026 across 2,069 records from ten searches, then Oct 31 across 3,540 more from twenty searches aimed at the likeliest providers (hospitals, suppliers, older enumerations, many states): not one had any. CMS appears to no longer publish them; the official provider page still shows an empty "Other Identifiers" table. The structure is documented (number, type code and description, state, issuer; up to 50), so they could be shown if they ever appear.
- **The primary taxonomy isn't always listed first** (A4). In 28 of 113 Florida hospital records with taxonomies, the one flagged `primary: true` came later. Like addresses, it has to be picked by its flag, not its position.
- **Endpoints** are the provider's electronic addresses for receiving patient records from other healthcare organizations: a Direct secure-messaging address (like secure email between providers), a FHIR URL (the provider's own health-records API), or other exchange URLs. The official page shows them under "Health Information Exchange". Each has a type and its description, the address, an optional description, a use (`DIRECT`, `HIE`, `OTHER` with its own description), a content type (`CSV`, `OTHER` with its own description), an affiliation flag `Y`/`N` with an optional network name, and its own postal address. Fields are often missing, and descriptions are sometimes empty strings.
- Individual `basic` fields include `name_prefix`, `name_suffix`, `credential`, `sex`, `sole_proprietor`, `enumeration_date`, `last_updated`, `status` ("A" for active). Organizations add `organizational_subpart` and the `authorized_official_*` fields.
- Empty values sometimes come back as the placeholder `"--"` (A9) (e.g. `name_suffix: "--"`). Fields with no value at all are simply missing (e.g. no `certification_date`).
- The data is refreshed daily.
- CMS notes that having an NPI does not mean a provider is licensed or credentialed.

## Steps and their security, data-integrity and failure concerns

**Where the code lives:** everything that talks to CMS or holds its data is in one feature folder, `app/Npi/`: the `NpiRegistry` service, its exception and `MatchNote` (the results page's match note) at the top, and the readonly value classes `SearchCriteria` and `Provider` (with `Address`, `Taxonomy` and the other parts of a record) in `app/Npi/Data/`, along with `ApiValue`, which reads one value from a record. The Livewire pages are in `app/Livewire/`.
- **Why:** a feature folder keeps everything about the NPI API together (with `Data/` for the readonly classes and `Rules/` for the validation rules), and it shows the app's shape at a glance: the UI in one place, the API in another.

### 1. `NpiRegistry` service (`app/Npi/NpiRegistry.php`)

- `search(SearchCriteria $criteria, int $page = 1): array` returns `Provider[]`, as many as the search's page size (`SearchCriteria::perPage()`, 50 by default).
- No separate lookup method. **Why:** the details come from the search results already on the page, so a second API call would only use up the rate limit.
- The API's base URL and version are in `config/services.php` (`services.npi_registry`); the URL can be overridden with `NPI_REGISTRY_URL`.
- The page size comes from the search (`SearchCriteria::perPage()`). The API's limits are constants on `NpiRegistry` (`MAX_SKIP = 1000`, `MAX_RESULTS = 1200`), and `NpiRegistry::lastPage($perPage)` is 1,200 ÷ the page size. **Why not config:** they're the API's limits and the paging math built on them, not settings that change between environments.
  - Until the page-size choice, the page size and last page were the constants `PER_PAGE = 50` and `MAX_PAGE = 24`.
- It sends a GET with `version`, `SearchCriteria::toQuery()`, `limit` and `skip`, as a query array the HTTP client URL-encodes, and turns each result into a `Provider`, in the order CMS sent them.

**Why a service class:** the Livewire component stays about the UI, and the API rules live in one place that can be tested with faked HTTP.

Concerns:
- **Only whitelisted parameters are sent:** `number`, `enumeration_type`, `taxonomy_description`, `first_name`, `use_first_name_alias`, `last_name`, `organization_name`, `address_purpose`, `city`, `state`, `postal_code`, plus `version`, `limit` and `skip`. Empty values are dropped. User input never builds the URL by hand; `Http::get()` encodes it.
  - **Why:** nothing the user types can add or change a parameter, and every request is predictable and testable.
- **Page bounds:** `page` is clamped to 1 through the last page inside the service (24 at 50 per page; 12, 8 and 6 at 100, 150 and 200).
  - **Why:** the API can't return more than 1,200 rows (A16), so no caller can ask for a page past the end.
  - **This note used to say "`skip` can never go past 1,150", as if that were safe.** It wasn't: CMS treats any `skip` over 1,000 as 1,000 (A1), so pages 22–24 showed page 21's rows (B1). See "Paging past row 1,000" below.
- **Paging past row 1,000** (A1, B1). **Built Oct 31, 2026.**
  - **What went wrong:** see A1 for what the API does, which page sizes it affects and why. In short, page 22 sent `skip=1050&limit=50`, CMS answered with page 21's rows, and the page showed them under "Results 1,051 – 1,100".
  - **Why the tests missed it:** every fake CMS response in the tests is the same fixture, whatever `skip` the request sends. The tests checked that page 22 *sent* skip 1,050, which it did; nothing checked which rows came *back*, because the fake can't behave like the real cap.
  - **The fix:** work out the row the page starts at, send a `skip` of at most 1,000, raise `limit` by the difference, and keep only the page's rows from the response:
    - `offset = (page - 1) × 50`; `skip = min(offset, 1000)`; `extra = offset - skip`; `limit = 50 + extra`; keep rows `extra` to `extra + 49`.

    | Page | Rows | Request | Rows kept |
    |---|---|---|---|
    | 1–21 | 1–1,050 | unchanged (`extra` is 0) | all |
    | 22 | 1,051–1,100 | skip 1,000, limit 100 | 51–100 |
    | 23 | 1,101–1,150 | skip 1,000, limit 150 | 101–150 |
    | 24 | 1,151–1,200 | skip 1,000, limit 200 | 151–200 |

    Page 24 needs limit 200, the API's maximum, which is why 1,200 is the real ceiling.
  - **Why this works:** checked against the live API (see API facts, Paging): the order is the same whatever the `limit`, the first 50 rows of skip 1,000 / limit 200 are exactly page 21, and pages 20–24 built this way gave 250 distinct rows.
  - **Cost:** pages 22–24 download 100, 150 and 200 rows to show 50. Still one request per page, and the cache still holds only the page's 50 rows.
  - **Why not the official site's endpoint** (S7), which goes to 2,100: it's internal and undocumented. The public API is the one CMS publishes for other apps, and the spec's 1,200 matches it.
  - **In the code** (`NpiRegistry::search()`): `rowsBefore = (page − 1) × page size`, `skip = min(rowsBefore, 1000)`, `rowsToDrop = rowsBefore − skip`, `limit = page size + rowsToDrop`, then `array_slice` keeps the page's rows. The same calculation works at every page size.
  - **Tests** (`tests/Feature/NpiRegistryPagingTest.php`), with a fake CMS that answers by the `skip` and `limit` it receives and caps them like the real one: the requests and rows for every page past row 1,000 at 50, 100, 150 and 200 per page; all 1,200 results once and in order at each size, never sending `skip` over 1,000 or `limit` over 200; clamping to the last page for each size; a short last page and a page past the end. The results page shows "Results 1,051 – 1,100" with the right rows on page 22. A live test checks that page 22 continues from page 21 without repeating it, against the real API's rows from 1,001 on.
  - **Four existing tests changed with the fix** (approved): two in `NpiRegistryTest` and one in `SearchResultsTest` expected page 24 to send `skip=1150`; they now expect skip 1,000 with limit 200. One in `SearchResultsTest` relied on a fake that ignored `skip`; it now uses the capping fake.
  - **Checked in the browser** against the real API (City: Orange, Oct 31, 2026): at 50 per page, pages 21, 22 and 24 show their own rows with no overlap; at 150 per page, page 7 shows "Results 901 – 1,050" and page 8 "Results 1,051 – 1,200" with no Next, and page 8 includes page 22's rows from 50 per page.
- **Exact matches only** is translated by `SearchCriteria::toQuery()`, not here (see step 2). The service sends whatever `toQuery()` returns, plus `version`, `limit` and `skip`.
- **Every failure becomes an `NpiRegistryException`** with a message that's safe to show the user and, for problems with the search, the errors per field. The details go to the log.
  - **Why:** users shouldn't see stack traces or raw API text they can't act on, and someone looking into a problem needs the details.
- **No response:** a 10-second timeout (`services.npi_registry.timeout`), and connection failures are tried 3 times in all, a short pause apart. Then: "The NPI Registry did not respond. Please try again in a moment." Logged as a warning.
  - **Why:** a slow government API mustn't hang the page, and a brief network blip shouldn't fail a search.
- **Busy (HTTP 429)** (A15): "The NPI Registry is busy right now. Please try again in a few minutes." Not retried; logged as a warning.
- **Server error (other non-2xx):** "The NPI Registry is not available right now. Please try again later." Not retried; logged as an error with the status and body.
  - **Why no retry for 429 or 5xx:** retrying only adds load to a server that's already struggling, and CMS limits queries per hour.
  - **Why warning vs. error:** warnings for problems on CMS's side that usually pass on their own (no response, busy); errors for things someone should look at (a CMS server error, or a bug in the app).
- **API errors in a 200 response** (A5): each one goes on the field it's about, like a validation error, under the overall message "The NPI Registry could not run this search."
  - **Why:** the API reports errors with a success status, so checking the HTTP status alone would treat errors as "no results".
  - `generic` (error 13, mixing person and organization fields) goes under `search`, shown at the top of the form.
  - Error 14 ("No taxonomy codes found") becomes "No specialty matches that description." It's the one the app's validation can't catch first, since the API checks the text against the official taxonomy list.
  - An error on a parameter the user doesn't control (`version`, or anything else not in `SearchCriteria::FIELDS`) is a bug in the app: the user gets "Something went wrong searching the NPI Registry. Please try again later." and the details are logged as an error.
- **Malformed responses:** a missing `results` key is treated as no results, not a crash.
- **Caching:** each search and page is cached for 1 hour (`services.npi_registry.cache_seconds`), keyed by `SearchCriteria::cacheKey()` plus the page number (after clamping, so page 99 and page 24 share an entry). With the page-size choice, the page size is part of the key too.
  - **What's cached is CMS's raw `results` list, not `Provider` objects.** `Provider`s are rebuilt from it on every request. **Why:** a change to `Provider` takes effect at once instead of an hour-old cached object being shown, and plain arrays can't break when a class changes.
  - **The cache is kept in files** (`CACHE_STORE=file`), and so are sessions. **Why:** with nothing else to store, the app needs no database or Redis to run, so setting it up is clone, `composer setup`, `php artisan serve`. A busier deployment could switch to Redis by changing `.env`, without a code change.
  - **Failures are never cached.** No response, busy, server errors and API errors about the search all throw before anything is stored, so the next attempt asks CMS again. **Why:** a brief outage mustn't stick for an hour.
  - **Why:** CMS limits queries per hour (A15), and Previous, refresh, Back and expanding a provider (each of which re-renders the component) would otherwise repeat calls. The data is public and refreshed daily, so an hour-old copy is fine.

### 2. `SearchCriteria` value object (`app/Npi/Data/SearchCriteria.php`)

- Readonly class holding the cleaned-up search values. Its constructor is private, so the only way to make one is `fromArray()`.
- `fromArray(array $input)` builds it from the form or the results URL.
- `rules()` holds the validation rules from step 4, used by both pages.
- `toArray(): array` for the results URL and the Modify search link, `toQuery(): array` for the service, `summary(): array` for the results page's summary line, and a stable `cacheKey()`.
  - **Why no separate `toUrl()`:** `toArray()` is already the URL form. Its values are cleaned, in a fixed order, and read back through `fromArray()` to the identical search (a test proves the round trip), so a `toUrl()` would only return the same thing.

**What `summary()` shows:** label and value pairs in field order, for people to read: "Provider type: Individual" and "State: Florida" instead of the codes, a ZIP+4 with its dash back (32304-1669), and "Matching: Exact matches only" last when the search is exact.

**What `cacheKey()` is built from:** the API query (`toQuery()`), not the raw fields.
- **Why:** two searches that send CMS the same request should share cached results. `rob*` with and without Exact send the same query (a wildcard is sent as typed either way, and nicknames don't apply to it), so they share a key. `robert` with and without it send different queries, so they don't. Typing differences that `fromArray()` cleans up (case, spaces, order) also give the same key.

**Why:** it is the single place that decides which parameters reach the API and which fields a URL may carry, so the whitelist can be tested on its own. Sharing one set of rules means the form and a hand-edited URL are validated the same way.

**The field list is a class constant (`SearchCriteria::FIELDS`), not configuration.**
- **Why:** each field comes with code that must change with it: a validation rule, how it's sent to the API, its summary label, its form field and its tests. A field added only in config would arrive with none of those, and would quietly widen the whitelist of what reaches CMS. Config is for values that change without code changes (state list, provider types, address types, timeouts); the field list isn't one of them.
- Everything else (the pages, the summary) uses `SearchCriteria::FIELDS` and `fromArray()` rather than its own copy of the field names.

**What `fromArray()` does to raw input, in order:**
1. **Reads only the known fields.** It loops over `FIELDS`, not over the input, so anything else is never looked at. `limit`, `skip` and `pretty` are real API parameters, but users must not set them; the service does.
2. **Accepts only strings.** A query string can also produce arrays (`?last_name[]=smith`). Casting an array to a string gives the text "Array" (a search for providers named Array) or, in the running app, an error page. Non-strings are skipped.
3. **Converts accented letters to plain ones** (A7, B2; Muñoz → Munoz, and a curly apostrophe ’ → '). The API rejects accented letters and stores names without them, so the official site finds nothing for Muñoz. Only non-ASCII characters are converted: converting the whole value would also silently strip control characters such as null bytes, and those must reach validation and be rejected rather than quietly cleaned.
4. **Trims whitespace** and treats a blank value as not given.
5. **Uppercases the state, provider type and address type codes** (`fl` → `FL`, `npi-1` → `NPI-1`). The API ignores case in these, so they're the same search and should share one URL and one cache key, and validation only has to know the uppercase codes. Names and cities are left as typed.
6. **Drops the dash from a ZIP+4** (32304-1669 → 323041669), the way people and the Postal Service write it; the API takes digits only. Only that exact shape is changed. Any other dash (323-04) is left for validation to reject, because it's a typo, not a format.

The values always come back in `FIELDS` order, whatever order the input used.
- **Why:** the same search always produces the same URL and the same cache key.

**`per_page` is in `FIELDS` but isn't part of the search.** Being in `FIELDS` means it's read from the URL, cleaned and validated like the rest, and nothing else can sneak in. But `toQuery()` leaves it out, `summary()` doesn't show it, `fromArray()` drops the default 50, and it doesn't count as something to search by.

**What `toQuery()` sends to the API:** the user's part of the request; the service adds `version`, `limit` and `skip`.
- Every field passes through unchanged, since the app's field names are the API's parameter names.
- **Unless the search is exact,** last name, organization name, city and a 5-digit ZIP get a trailing `*`, so they match by their start like the official site's default (D2, D3). A value that already ends in `*`, is shorter than 2 characters (the API needs 2 before a `*`), or is a ZIP+4 is sent as typed. The first name is always sent as typed, so the API's similar-name matching applies (B6).
- **`exact` and `per_page` aren't sent.** Exact sends every value as typed and, with a first name that has no wildcard, adds `use_first_name_alias=False` ("no nicknames"; the API's default is True) right after it.
  - **Why only then:** the API docs say the nickname setting doesn't apply to wildcard searches, and without a first name it means nothing.
- **The `*` exists only here,** in the request to CMS: the URL, the form and Modify search keep what the user typed.

### 3. `Provider` value object (`app/Npi/Data/Provider.php`)

- Readonly class built from one API result: `Provider::fromApi(array $result)`.

**Why:** the views work with clear properties instead of digging through nested API arrays, and the odd cases in the data are handled and tested in one place.

Concerns:
- **Placeholder values** (A9): `"--"` is treated as empty everywhere, by `ApiValue::from()`, which every class that maps part of a record uses (see "Refactoring after the features were built").
  - **Why:** otherwise a name would show with a trailing "--", as in "JOHN SAMPLE --".
- **Codes to labels:** `status` "A" becomes "Active", `sex` "M"/"F" becomes "Male"/"Female", sole proprietor and organization subpart "YES"/"NO" become "Yes"/"No", and the enumeration type becomes "Individual" or "Organization".
  - **An unknown code is shown as CMS sent it** (a status of "D", a sex of "X"), rather than guessed at.
  - Sex and sole proprietor only apply to individuals; organization subpart and the authorized official only to organizations.
- **Dates are shown as CMS gives them** (`2014-02-25`), the same format as the official provider page.
- **Authorized official** (organizations): "prefix first middle last suffix, credential", title and phone, with the phone formatted like address phones. Shown as the organization's contact, never as the provider's name.
- **Display name by type:** NPI-1 is "prefix first middle last suffix, credential" (the list shows it without the prefix). NPI-2 is `organization_name`. The authorized official is never shown as the provider's name, only as a labeled contact for organizations.
  - **Why:** organization records have no first or last name, but they do carry the official's name, which is easy to mistake for the provider's.
- **Missing fields:** every field is optional in practice. Use null-safe defaults so one odd record can't break the list.
- **Addresses:** keep the primary practice location, mailing address and every `practiceLocations` entry, each as a small readonly `Address` object (`app/Npi/Data/Address.php`), so views read `$provider->primaryAddress->city` instead of nested arrays.
  - **Picked by label, never by position** (A2): the primary practice address is the `LOCATION` entry and the mailing address the `MAILING` entry of the record's `addresses` list (see API facts: the documented order is wrong for about 7 in 10 records).
  - **Secondary locations come only from `practiceLocations`** (A3). Those entries are also labeled `LOCATION` (seen in a pharmacist's record with the primary in Madison and a secondary location in Tallahassee), so the primary must be looked up in `addresses` only; otherwise a secondary location could be shown as the primary.
  - A record with no addresses gives no primary or mailing address and no secondary list, rather than an error.
- **Match note** (A11, S3), in its own class, `MatchNote` (`app/Npi/MatchNote.php`): the list always shows the primary practice address. `MatchNote::for($provider, $criteria)` returns a sentence for a smaller line under it, such as "Matched on mailing address: TALLAHASSEE, FL 32312-0001", or null for no line.
  - **It only explains results; it doesn't change the search.** CMS decides which providers match; the note compares the search with each result's addresses afterwards.
  - **No note** when the search had no city, state or ZIP; when the primary practice address matches them; when the user chose Address type "Primary practice location" (CMS only returned providers whose primary address fits, so there's never another address to point to); or when no single address matches every searched field.
  - **Otherwise, the first match by the chosen address type:**
    - Mailing: the mailing address.
    - Secondary or Any practice location: the first secondary location that matches.
    - Any: the first secondary location that matches, then the mailing address. **Why secondary first:** a place where the provider works says more than where they get mail.
  - **How fields are compared, the way the API matches them:** city ignoring case, with a trailing `*` matching the start (`tall*`); state exactly; ZIP by its first digits, so a 5-digit ZIP or `3231*` matches a ZIP+4.
  - **Every searched field must match the same address.** City Tallahassee with ZIP 32327 fits a mailing address in Tallahassee by city and a primary address in Crawfordville by ZIP, but neither on both, so there's no note. **Why:** better no note than a wrong one.
  - **Why a sentence, not an address:** the earlier plan had `matchedElsewhere()` return the address. Returning the finished sentence lets the view just print it, and lets the tests check the exact wording.
  - **Why the note at all:** the search may have matched a secondary or mailing address. The official site always shows the primary practice address, which is correct, but then nothing in the row shows why the provider matched (a Tallahassee search shows an address in Crawfordville). Keeping the column as the primary practice address keeps its header true, and the note explains the match.
- **Taxonomies:** all of them, in the order CMS gives them, each with code, description, state, license and whether it's primary, like the official page's table.
  - **Primary taxonomy** (for the results table, A4): the one flagged `primary: true`, which isn't always first; if none is flagged, the first.
- **Other names:** an organization's "Doing Business As" and "Other Name" entries, and an individual's former names built like their full name ("Mrs. MARY FORMER OLDNAME, R.PH.").
- **Other identifiers** (A10), each a small readonly `Identifier` (`app/Npi/Data/Identifier.php`). Built Oct 31, 2026.
  - **What they are:** numbers that let insurers match the NPI to the provider's older IDs, such as a Medicaid number (the API page: "Used to match NPIs to insurers").
  - **Fields, from the API page:** `identifier` (the number), `code` (its type) and `desc` (the type in words, derived from the code), `state`, and `issuer`. Valid issuers are Medicaid and Other; for Other, `issuer` names the actual issuer.
  - **Shown as Issuer, State and Number,** like the official page. The issuer is the named `issuer` when there is one, otherwise `desc`, otherwise the code as CMS sent it.
    - **Why the named issuer first:** a bare "Other" says nothing, the same reason endpoints show their specific description instead of "Other". It also avoids relying on how `desc` is spelled, which can't be checked without a real record.
  - **An entry with no number is skipped,** as are non-object entries, and `"--"` counts as empty, as everywhere else.
  - **Why show them at all when none have been seen:** about 5,600 records is a sample, not proof (A10). If a record has them, they can matter to the people BetterRX serves, who work with insurers such as Medicaid, and an empty section costs nothing because it's hidden.
  - **The risk:** the fields come from the API page, not from a real response, so a real record could differ (for example, `desc` in a different case). The display falls back field by field rather than failing, and the live tests would be the place to add a check if one ever turns up.
- **Endpoints** (the details panel's "Health information exchange" table):
  - The type, use and content type are shown in words ("Direct Messaging Address", "Health Information Exchange (HIE)"). When the use or content type is just "Other", its specific description is shown instead, since a bare "Other" says nothing.
  - Affiliation shows the network's name when there is one, "Yes" when there isn't, and "No" when not affiliated, rather than a bare Y or N.
  - Missing fields and empty-string descriptions both count as no value.
  - **Why keep it:** BetterRX connects hospices, pharmacies and prescribers, so how a provider receives records electronically may matter to its users. The class is still called `Endpoint`, after CMS's field, with a comment that it's the provider's address, not an API of this app.
- **Formatting** (`Address`):
  - A 9-digit ZIP is shown as `32304-1669`; anything else (a 5-digit ZIP, a foreign postal code like `M5V 2T6`) is kept as given.
  - One display line, `CRAWFORDVILLE, FL 32327-0706`, for the list and the details.
  - Phone and fax: exactly 10 digits, however punctuated (`8502221963`, `(850) 222-1964`), become `850-222-1963`. Anything else, such as an international number, is kept as given rather than guessed at.
  - **Country only outside the U.S.,** like a mailing label. The app doesn't search by country, but a provider can still have a foreign address (the API returns them for `country_code=CA`).
  - **Map link to Google Maps,** opening in a new tab. The official provider page's "View Map" also goes to Google Maps, after a "you are leaving this site" dialog; the app's opens in a new tab, like its other outside links, so no dialog is needed.

### 4. Search validation (`SearchCriteria::validator()`, used by both pages)

**How it's organized:**
- `SearchCriteria::validator($input)` cleans raw input with `fromArray()`, then validates it with `rules()` and `messages()`. The search form uses it, and so will the results page for a hand-edited URL, so both show the same wording.
- **The format rules are rule classes** in `app/Npi/Rules/`, each owning its pattern and its message: `NpiNumber` (exactly 10 digits), `ZipCode` (5 or 9 digits, or `21*`) and `SearchText` (the API's characters, the trailing-`*` rule and a length limit, with an option for `@` in organization names).
  - **Why classes:** each pattern sits next to the message that explains it, and `rules()` reads like a description (`'number' => [new NpiNumber]`) instead of a list of long regular expressions.
- **The cross-field and list rules stay Laravel built-ins** (`required_without_all`, `prohibits`, `prohibited_if`, `Rule::in`, `max`), with their wording in `SearchCriteria::messages()`.
  - **Why not classes too:** the built-ins already say exactly what they do; rewriting them would mean re-implementing Laravel.
- **The wording is plain** ("An NPI number is exactly 10 digits.") instead of Laravel's defaults ("The number field format is invalid."), and each field gets one message: `SearchText` checks the length first, so a long value with a bad character isn't reported twice.


**Why validate here at all:** mirroring the API's rules gives the user a clear message next to the right field, and saves a request against the hourly limit. The results page re-validates because its URL can be edited.

**Validation always runs on the output of `fromArray()`,** never on raw input, so it sees the same converted, trimmed values that will be sent to CMS.

**Whose job is hostile input?** CMS protects its own systems: it validates what it receives and rejects odd characters itself. The app's job is everything the input touches on its side:
- **The app's pages.** The criteria come back onto the results page (summary line, Modify search link), and they're in a shareable URL. A link like `/results?last_name=<script>…` sent to a BetterRX user would run that script in their browser on the app's site (reflected XSS) if the app printed it unescaped. Blade escaping is the main defense; validation is a second layer.
- **The app's request to CMS.** Values are sent as an array to `Http::get()`, which URL-encodes them, so `smith&limit=200` can't add a parameter.
- **The app's logs.** A line break in input could forge fake log entries.
- **The app's rate limit.** CMS limits queries per hour; rejecting junk in the app keeps that quota for real searches.

So the rules mostly mirror CMS's own, for a better user experience, and the hostile-value tests are a cheap check that they really reject dangerous characters. They're not meant to be an exhaustive list of attacks.

Concerns:
- **Where errors go:** a problem with the search as a whole is reported under the key `search` and shown at the top of the form. A conflict between fields is reported on the field the user should change, next to it.
- **At least one real field:** NPI, taxonomy, first name, last name, organization name, city or ZIP (`SearchCriteria::SEARCHABLE_FIELDS`). State, provider type and address type only narrow a search, alone or together, and Exact matches only is a setting.
  - **Why:** the API rejects state, provider type and address type on their own (A14, errors 07, 09, 10). Exact matches only is a setting, not something to search by.
  - Written with Laravel's built-in `required_without_all` on the `search` key.
- **No mixing person and organization fields:**
  - Organization name with a first or last name: error on organization name (`prohibits`).
  - Provider type Individual with organization name: error on organization name (`prohibited_if`).
  - Provider type Organization with a first or last name: error on that name field (`prohibited_if`). The provider type is the user's choice; the name is what doesn't fit it.
  - The form hides the fields that don't apply to the chosen provider type, and the server still validates.
  - **Why:** these combinations are API error 13 (A14). Hiding fields prevents most mistakes, and server validation catches the rest, because the browser can't be trusted.
  - **Why built-in rules:** `required_without_all`, `prohibits` and `prohibited_if` already say exactly this, so there's no custom validation code to maintain or explain.
- **Exact matches only:** its only valid value is `1`, and it can go with any field.
  - **Why the label** (S5, D2): it does what the official site's checkbox does, for every text field, so it carries the same name.
- **NPI:** exactly 10 digits. No wildcard: the API only allows wildcards in names, cities and ZIP.
- **ZIP:** 5 or 9 digits, or 2+ digits followed by `*` (the docs' example is "21*"). A ZIP+4 with a dash is accepted because `fromArray()` has already removed the dash.
- **State, provider type and address type:** must be one of the codes in `config/npi.php` (`Rule::in()` on the list's keys).
  - **Why the config lists:** they're the same lists that fill the form's dropdowns, so the form and validation can't disagree.
  - **Why validate a dropdown at all:** the results URL can be edited. And for state it matters more than it looks (A8): the API answers an unknown state like `XX` with 0 results and no error, so without the app's check a typo would show a misleading "No providers found".
  - "Any" in the form means the field is left out, so `ANY` as a value is rejected.
- **Taxonomy description:** no character rule, only a length limit of 200.
  - **Why no character rule:** the API documentation doesn't establish one, and the API already checks the value against the official taxonomy list itself, rejecting bad characters and unknown descriptions with its own errors. Any rule the app added would be a guess that could block a real specialty.
  - **Why a length limit:** it keeps huge values out of the app's URLs, logs and summary line. 200 is about double the longest real descriptions seen, so it can't plausibly block one.
  - A test passes `pharm=`, a character the API rejects, to show the decision is deliberate.
- **Names and city:** letters A–Z, digits, spaces and the API's allowed special characters `& ' : , / - ( ) . # " ;` (`@` too, in organization name only). An optional trailing `*` is allowed only after 2+ characters. Max length 100.
  - **Why these characters:** they're taken from the API docs, so valid searches like "O'Brien", "Smith-Jones", "CVS/pharmacy" and "Smith & Sons, LLC" aren't blocked. Blocking all symbols would block real names.
  - **Why only A–Z:** the API rejects accented letters; `fromArray()` has already converted them.
  - Rejected as a result: `< > { } $ % \ | =`, line breaks, null bytes and other control characters, and anything over 100 characters. `../../etc/passwd` is accepted as a name, since it's made of allowed characters, and that's harmless: it's only ever sent to CMS as an encoded search value, never used as a path.
  - **How the pattern is written** (in `SearchText`): anchored with `\A` and `\z`, not `^` and `$`, because `$` also matches just before a trailing newline. The special characters are escaped with `preg_quote()`, and the length is checked before the pattern so a long value gets the clear "Use 100 characters or fewer." message.
- If the API still returns an error, show its messages on the results page with a Modify search link.

### 5. `SearchForm` Livewire page component (`/`)

- The search fields are public properties bound to the URL with `#[Url]`.
  - **Why:** Livewire sends its updates as POST requests (to `/livewire/update`), just like the official site. `#[Url]` keeps the typed values in the address bar, so **Modify search** can link to `/?…criteria…` and get the form filled in, and Back from the results returns to a filled-in form.
- **It never calls CMS.** It validates, then sends a valid search to `/results`, which does the searching.
- `search()`: clears old errors, validates the form's values with `SearchCriteria::validator()` (which cleans them with `fromArray()` first, the same as the results page), then redirects to `/results` with `SearchCriteria::fromArray()->toArray()`.
  - **Why clean before validating:** the form then behaves exactly like a hand-edited results URL (accents converted, codes uppercased, the ZIP+4 dash dropped), and what's validated is what's sent.
  - **Why clear old errors first:** fixing one field mustn't leave its old error showing.
- **Error names:** validation uses the API's field names (`last_name`), but the form's properties use PHP names (`lastName`), and an error only shows next to its field when the names match. So each error is reported under the property's name, from one `PROPERTIES` map. A whole-search error stays `search` and shows at the top of the form.
- **Filling in from the URL** (`mount()`): Modify search and hand-edited links go through `SearchCriteria::fromArray()` first, so unknown keys and non-text values are ignored and codes are uppercased.
  - **Why:** a dropdown can only show a value that matches one of its options exactly, so `fl` would quietly show as "Any".
- **Changing the provider type clears the name fields that don't apply** (Individual clears organization name; Organization clears first name and last name), and the form hides them. Exact matches only stays as it is: it applies to every field.
  - **Why:** otherwise a hidden value would still be sent and fail validation on a field the user can't see.
- **More filters opens by itself** when provider type, organization name or address type has a value, so after Modify search no value is hidden in a closed section.
- Search shows a loading state and is disabled while the request runs.
- **Results per page:** a select next to Clear and Search, 50 by default, filled in from the URL like the other fields. See "Why the page size is chosen on the form".

### 6. `SearchResults` Livewire page component (`/results`)

- `mount()`: validates the query string with `SearchCriteria::validator()` (the same rules and wording as the form) and keeps the cleaned criteria. If it's invalid, the page shows the errors and a Modify search link, and never calls CMS. Values that aren't search fields (`limit`, `skip`) are ignored.
- The criteria are a `#[Locked]` public property.
  - **Why:** the criteria only come from the URL on page load. `#[Locked]` makes Livewire reject any later request from the browser that tries to change them, so Previous and Next can only ever page through the search that's on screen.
- `page` uses `#[Url(history: true)]` and is clamped to 1 through the last page for the page size on every render.
  - **Why `history: true`:** by default `#[Url]` replaces the browser history entry, so Back would skip past every page. With `history: true`, each page change adds an entry, so Back goes to the previous page.
  - **Why clamp on every render:** the page can come from the URL or from a tampered request, so it's never trusted.
- `nextPage()` and `previousPage()`: change `page` by one, within the same bounds.
- `render()`: fetches the current page through `NpiRegistry` (from its cache when possible) and passes the providers to the view, with each one's match note from `MatchNote`. They're loaded into a private property, once per request, so they're never sent to the browser. The `SearchCriteria` is also built once per request, from the locked criteria.
- `toggleProvider($npi)`: open or close one provider's details. Open NPIs are kept in a small public array, `$expanded`.

Concerns:
- **Small state:** providers are never stored as public properties. The public state is the criteria, the page number and the open NPIs.
  - **Why:** see "Why Previous/Next paging" above.
- **Next shown only when** the current page is full (as many rows as the page size) **and** `page` is below the last page.
  - **Why:** without a total count (A6), a full page is the only sign there may be more. On the last exact page, Next may lead to an empty page, which shows "No more results" with Previous still available.
- **Expanded rows:**
  - `toggleProvider()` only accepts an NPI that is on the current page. Anything else is ignored.
    - **Why:** the NPI comes from the browser, so a tampered value must not grow the state or break the page.
  - `$expanded` is cleared on every page change.
    - **Why:** an open row from page 2 has no meaning on page 3, and clearing keeps the state small.
  - Not stored in the URL.
    - **Why:** it's a temporary view choice. Each panel links to the official provider page for anyone who needs a link to share.
- **After a page change,** scroll to the top of the results.
- **Loading states:** Previous and Next show a loading state (`wire:loading`) and are disabled while a request runs.
  - **Why:** prevents double-clicks from firing duplicate requests against the rate limit.
- **Errors:** an `NpiRegistryException` shows its friendly message, plus CMS's own messages about the search when there are any (e.g. "No specialty matches that description."), with Previous (when past page 1) and Modify search still available.
- **No results:** "No providers found" with Modify search on page 1; "No more results" with Go back a page on a later page.
- **The match note** under each row comes from `MatchNote::for()` with the search on screen.
- **The view reads only the real classes:** the prototype's temporary `PrototypeProviders` and its city-only match note are deleted, and so was the prototype's always-empty identifiers table. It comes back, shown only when a record has identifiers (A10).
- **Checked in a browser against the real API** (Oct 31, 2026): 50 rows, the summary in words, match notes on 10 rows; Next added `page=2` to the address bar, and the browser's Back button returned to page 1. Those last two are `#[Url(history: true)]` at work, which server-side tests can't see; the browser tests now check them on every run (see Testing).

### Refactoring after the features were built

Done Oct 31, 2026, without changing what the app does or what it sends to CMS; the full suite, browser tests included, passed after each step.

- **`ApiValue::from()`** (`app/Npi/Data/ApiValue.php`) reads one value from a record, treating a missing value and `"--"` as no value. It used to be `Provider::value()`, which `Address`, `Endpoint` and `Identifier` called 21 times, so those classes depended on `Provider` for a helper that isn't about providers.
- **`MatchNote`** (`app/Npi/MatchNote.php`) holds the match note, which used to be `Provider::matchNote()`. It explains search results, and it was the only reason `Provider` depended on `SearchCriteria`. The results page works it out for each provider and passes it to the view.
- **`SearchResults` builds the `SearchCriteria` once per request** (`search()`), instead of four times, so the copies can't drift apart.
- **Tests:** one `npiFixturePage()` helper replaced five copies of the fixture-loading code, and `tests/Feature/SearchFieldsTest.php` checks that every search field has a form property (in the same order), a validation rule and a summary label, so adding a field to one list and not the others fails a test. Each check was shown to fail when its mapping was removed.
- **Considered and not done:**
  - A separate mapper class for turning CMS records into `Provider`s. `fromApi()` named constructors on the readonly classes are readable and tested directly; a mapper would split the same code across two files without isolating anything new.
  - A registry describing each search field once. The form needs explicit typed Livewire properties, and `SearchCriteria` already centralizes validation and the API whitelist; the consistency tests catch drift at much less cost.
- **Mutation testing afterwards:** 703 caught. It found two real gaps in the match note, which tests had only been covering by accident: no exact search producing a note (so the whole-city comparison could be flipped unnoticed), and no provider without a mailing address. Both now have tests. Accepted survivors: the same kinds as before (casts, uppercasing a stored city, comparing the whole query), plus dropping the missing-address check, which only causes a PHP warning and still gives no note.

### 7. UI

- Tailwind. A responsive table, with cards on small screens.
- Columns: NPI, Name, Type, Primary Practice Address, Phone, Primary Taxonomy.
  - When the search matched a different address, a smaller second line in the address cell says so: "Matched on mailing address: Tallahassee, FL" or "Matched on secondary location: …".
  - **Why:** the same columns as the official registry, which users already know. The header stays true on every row, and the note explains results the official site leaves unexplained.
- Results page header: the search summary line, **Modify search** and **New search**.
- Form (`/`):
  - Required spec fields first.
  - Extra filters in a "More filters" section.
    - **Why:** the spec's fields stay front and center, and the extras are there when needed.
  - Results per page beside the Clear and Search buttons.
  - Exact matches only, above the page size and the buttons, with a hint saying what unchecked and checked mean.
  - Hint text: taxonomy matches part of a description, and ZIP takes 5 or 9 digits or the start of one with `*`.
- Details panel (a full-width row under the provider, or the bottom of the card on phones), in the official page's order:
  - Header: full name with prefix and suffix. Sex (individuals) or Organization Subpart (organizations).
  - NPI, enumeration date, last updated, certification date, type, sole proprietor (individuals), status.
  - Authorized official (organizations): name, title, phone, labeled as the organization's contact.
  - Addresses: primary practice location, mailing, and every secondary location, each with phone, fax and a map link. The address that matched the search is marked.
  - Taxonomies: primary yes/no, code and description, state, license number.
  - Other names, endpoints (Health Information Exchange), and other identifiers (Issuer, State, Number) when a record has any (A10).
  - Empty sections are hidden.
    - **Why:** the official page shows blank tables, which is noise (S6).
  - The CMS note that an NPI doesn't mean the provider is licensed or credentialed.
    - **Why:** in healthcare, users shouldn't read a listing as proof of a license.
  - "View on the official NPI Registry", opening `provider-view/{npi}` in a new tab.
  - Close buttons at the top and bottom of the panel. Closing from the bottom scrolls the provider's row back into view.
    - **Why:** a long panel pushes the rows below it down the page, and the user shouldn't lose their place.
- Accessibility: the NPI is a button with `aria-expanded` and `aria-controls`, so screen readers announce the panel as open or closed, and it works from the keyboard.
- Results heading: "Results 51 – 100", plus "(maximum 1,200)" on the last page (A16).
- All output is escaped by Blade (`{{ }}`). No `{!! !!}`.
  - **Why:** API data is outside input too, and escaping it prevents cross-site scripting.

## Testing (Pest)

- `Http::preventStrayRequests()` everywhere (set once in `tests/TestCase.php`, so any Feature test that makes an unfaked HTTP call fails instead of reaching CMS), and `Http::fake()` with fixture JSON: an individual, an organization, a secondary-location match, and an error response.
  - **Why:** tests are fast, repeatable, and don't use up the CMS rate limit.
- **Fixtures have the real API's structure but fake people** (`tests/Fixtures/npi/tallahassee-pharmacists-anonymized.json`). It was made from a real page of results (Tallahassee pharmacists, Oct 30, 2026) by replacing every name, organization name, street address, phone and fax, license number, the last 4 digits of each ZIP+4, and every NPI. Everything else is exactly as CMS sent it: every field, the address order, the `"--"` placeholders, `practiceLocations` labeled `LOCATION`, missing fields, codes, dates, credentials, taxonomies, cities, states and 5-digit ZIPs.
  - **Why fake people:** NPI data is public, but many individual providers are sole proprietors whose mailing address may be their home. Copying real names, addresses and phone numbers into a repo shared with others isn't needed to test the code, so the tests don't. Real structure keeps the fakes honest: the quirks the tests rely on are the API's, not invented ones.
  - **Fake NPIs start with 9.** Real NPIs start with 1 or 2, so a fake one can never point to a real provider.
  - The only test that sees real data is the opt-in live test, which calls the API and stores nothing.
- **How the tests are organized:**
  - `tests/Unit/SearchCriteriaTest.php`: what `fromArray()` does to raw input. Plain unit tests, since `SearchCriteria` needs nothing from Laravel there.
  - `tests/Feature/SearchCriteriaRulesTest.php`: the validation rules. Feature tests, because Laravel's validator needs the app booted. A helper, `errorsFor($input)`, runs input through `fromArray()` and then `rules()`, the same order the pages use.
  - `tests/Unit/ProviderTest.php`: `Provider::fromApi()` on fixture records. The helper `npiFixtureRecord($npi)` in `tests/Pest.php` pulls one provider's raw record from a saved API page in `tests/Fixtures/npi/`, so tests use what CMS actually sends rather than hand-made arrays; `npiFixturePage()` gives the whole page, for faking CMS.
  - **Each test file names the classes it tests with `covers()`** (for example `covers(NpiRegistry::class, NpiRegistryException::class)`). `vendor/bin/pest --mutate` then mutates only those classes and runs only the tests that cover them; `--everything` mutates every class in `app/`.
    - **Why:** the project guidelines ask for it, and it makes a mutation run say which tests are meant to protect which code. Added Oct 31, 2026, after the NpiRegistry survivors below were found.
    - **It changed no result:** before and after, both kinds of run reported the same 33 surviving and 656 caught mutations. Checked one by one, 32 of the 33 were already accepted as harmless in this plan; the other was the first-name message gap under SearchCriteria, now covered (32 surviving, 658 caught). The only difference was `NpiRegistryException`, which no file named at first; with it added to the errors tests, its one mutation is caught too (657).
    - The example tests and the live group have no `covers()`. The example tests don't exercise the app's own classes, and the live tests check CMS's responses, not the app's code.
  - `tests/Feature/SearchFieldsTest.php`: every search field has a form property (in the same order), a validation rule and a summary label (see "Refactoring after the features were built").
  - **Pest datasets** run one test against a list of inputs, each with a readable name ("script tag", "apostrophe"). Every rule is tested from both sides: values that must be rejected (hostile and malformed input) and real values that must be accepted (O'Brien, CVS/pharmacy, ZIP+4 with a dash), so the rules can't drift too loose or too strict.
- **SearchCriteria (`fromArray()`):**
  - Ignores unknown keys, including `limit`, `skip` and `pretty`.
  - Trims, and ignores blank values.
  - Ignores a field given as an array.
  - Converts accented letters; keeps a straight apostrophe and straightens a curly one.
  - Drops the dash from a ZIP+4 only; a dash anywhere else is left for validation.
  - Uppercases the state, provider type and address type codes.
- **SearchCriteria (`toQuery()`):**
  - Fields pass through with the API's names.
  - Unless exact, last name, organization name, city and a 5-digit ZIP get a `*`; first name, NPI, taxonomy and state don't; the user's own `*`, a 1-character value and a ZIP+4 are left as typed; 2 characters is enough. Exact sends everything as typed with `use_first_name_alias=False`, which is left out for a wildcard first name or no first name. The URL values never get a `*`.
- **SearchCriteria (URL, summary, cache key):**
  - `toArray()` round-trips through `fromArray()` to the same search.
  - `summary()` labels each field, shows codes as labels and the ZIP+4 with a dash, and adds "Matching: Exact matches only" for an exact search (Feature test, since the labels come from config).
  - The same search gives the same cache key however it was typed; a different search gives a different key; searches that send the same API query share a key.
- **Mutation testing on SearchCriteria** (`vendor/bin/pest --mutate --everything`, Oct 30, 2026):
  - Found one real gap (B3): changing the extra characters allowed in names (then in `nameRules()`, now the `SearchText` rule) could quietly allow `!` in names, and no test noticed. Fixed by adding `smith!` to the hostile-values dataset.
  - **Accepted survivors:** removing or moving the `npi-search:` prefix in `cacheKey()`. The prefix only makes this app's keys easy to spot in the cache; Laravel's own cache prefix keeps apps apart if a cache store is ever shared. Testing the exact key text would pin an implementation detail without protecting any behavior.
  - The `FIELDS` and `SEARCHABLE_FIELDS` lists show as "uncovered": PHP evaluates constants when the class loads, so coverage can't attribute them to a test. They're tested in practice; removing a field breaks several tests.
  - Every other mutation of `SearchCriteria` was caught at the time. A later run (Oct 31, 2026) found one more real gap: deleting the plain message for a first name with provider type Organization went unnoticed, because the test for that conflict used a last name. A test for the first-name case now covers it.
- **Mutation testing on Provider, Address and Endpoint** (Oct 30, 2026):
  - The first run left 44 mutations uncaught. About half were real gaps, now covered by tests:
    - a name suffix ("CHRIS ALAN PLACEHOLDER Jr., PharmD");
    - the state in the match note (a primary address in Georgia, a mailing address in Florida) and a full 9-digit ZIP search;
    - sex `F` as "Female";
    - an odd record: a name given as a list, stray spaces, non-object entries in the lists with good entries after them, a former name with only a credential, and an organization that names no official;
    - addresses with only some parts (only a second street line, no city, only a city) and the country in a foreign address's map link;
    - endpoint fallbacks: a "use" of Other with its own description, codes without descriptions, and no address.
  - Three constructor defaults that `fromApi()` always overrides were removed (`Taxonomy` and `Address` values are now required), which made the code simpler and removed their mutants.
  - **Accepted survivors (16)**, none of which can change what a user sees:
    - `(string)` casts before text functions: the result is the same without them, and they're kept to avoid PHP 8.5 deprecation warnings on a missing value.
    - Defaults for data CMS always sends: an organization name, the NPI number, a taxonomy's `primary` key.
    - The suffix in former names and in the authorized official's name: no real response checked had either, so there's no honest example to test with.
    - Comparing the whole search instead of only its address fields in the match note: the other fields have no address to compare, so the result is the same.
    - Uppercasing a stored city before comparing: CMS stores cities in capitals.
    - An endpoint's content-type description versus its code: in real data they're the same text (`CSV`), and "Other" is replaced by its specific description.
    - Filtering empty parts of an endpoint's location: they were already removed.
- **Mutation testing on NpiRegistry:**
  - **First run (Oct 31, 2026)** reported every mutation caught except the `PER_PAGE` and `MAX_PAGE` constants ("uncovered" for the same reason as `SearchCriteria`'s field lists; changing either breaks the paging tests).
  - **A later run the same day, on the same code and Pest version, found 16 survivors** (the same with the mutation cache cleared, and in serial and parallel runs). Why the first run didn't report them is unknown; its full output wasn't kept.
  - **10 were real gaps, now covered:**
    - `search()` with no page wasn't tested, so a default of page 2 went unnoticed. New test: no page means skip 0.
    - Nothing sent a `results` list with a non-object entry, so removing the filter (which would crash the page) went unnoticed. New test: such entries are skipped, and the providers keep CMS's order.
    - The log tests only checked that a warning or error was logged, not what it said. They now check the message and its details: the query and the connection error; the query on a 429; the query, status and body on a server error; and CMS's error list for a parameter the app controls.
    - Each was confirmed by rerunning that mutation alone: all 10 now fail a test.
  - **6 accepted survivors**, none of which changes what a user sees or what CMS is sent:
    - The cache key without its `:page:` separator, or with its parts swapped (3): every page still gets its own key. Removing the page number itself does fail the cache tests (checked by hand).
    - A default page of 0 instead of 1: the next line clamps it back to 1.
    - The retry pause of 199 or 201 ms instead of 200 (2): only the wait changes, and tests fake the sleep.
- **Mutation testing after the paging fix and the page-size choice** (Oct 31, 2026): 678 caught. One real gap, now covered: the form's page-size options could lose their values (0–3 instead of 50–200) without a test failing; a test now checks each option's value. Accepted survivors, none of which changes what a user sees or what CMS is sent:
  - The cache key's `:per-page:` and `:page:` separators removed or its parts reordered (6): with page sizes of 50, 100, 150 and 200, every page still gets its own key.
  - `continue` changed to `break` where `per_page` is skipped (2): it's the last field in `FIELDS`, so both stop in the same place.
  - The page-size rule given numbers instead of text: Laravel's `in` rule compares as text, so `'100'` still matches.
  - `array_values` removed before `array_slice`: `array_slice` numbers the rows from 0 anyway.
  - The `(string)` cast on the form's default page size: PHP turns 50 into `"50"` for the string property anyway.
  - The new constants (`PER_PAGE_OPTIONS`, `DEFAULT_PER_PAGE`, `MAX_SKIP`, `MAX_RESULTS`) show as "uncovered" for the same class-loading reason as `FIELDS`; changing any of them breaks the paging or validation tests.
- **Mutation testing after Exact matches only** (Oct 31, 2026): 695 caught. One real gap, now covered: the 2-character boundary (the code could have skipped 2-character values without a test failing); a test now checks `sm` becomes `sm*`. Accepted survivors, in the same groups as before: `continue` changed to `break` where `exact` and `per_page`, the last fields, are skipped; a missing `exact` counting as unchecked either way; comparing the whole query instead of only the address fields in the match note (the other fields have no address to compare).
- **Checked against the official site after it was built** (Oct 31, 2026), with the app's own code and the real API: KYLIE + Orange 14 unchecked and 6 exact, adding Behavior 8 and 5, ROBERT + SMITH + FL 19 exact. Unchecked, ROBERT + SMITH + FL first gave 19 to the official site's 21, missing 2 BOBBYs; that was B6, and after its fix it gives 21. All six now return the same providers as the official site, in the same order.
- **Service** (`tests/Feature/NpiRegistryTest.php`):
  - Done: exactly `version`, the search fields, `limit=50` and `skip` are sent, and nothing else; `skip` is `(page - 1) × 50` up to page 21; the page is clamped to 1–24 (0, negative, 25 and 1000, which sends page 24's skip 1,000 and limit 200); the limit and skip follow the chosen page size, and `per_page` is never sent; an exact search goes out as typed with `use_first_name_alias=False`, and other searches with `*` (`Tallahassee*`); results become `Provider` objects in CMS's order; only GET requests.
  - Errors (`tests/Feature/NpiRegistryErrorsTest.php`). Done: several API errors on their fields; `generic` under `search`; error 14's plain message; an error on `version` as the app's problem, logged with CMS's errors; no response twice then results (3 requests); no response three times, logged with the query and the error; busy (429) and server error (500) not retried, logged with the query (and the status and body for a server error); no `results` key; non-object entries in `results` skipped.
  - No page given means the first page (`tests/Feature/NpiRegistryTest.php`).
  - Paging past row 1,000 (`tests/Feature/NpiRegistryPagingTest.php`, A1). Done: with a fake CMS that caps `skip` and `limit` like the real one, the requests and rows for every page past row 1,000 at 50, 100, 150 and 200 per page; all 1,200 results once, in order, at each size, never sending `skip` over 1,000 or `limit` over 200; the page clamped to the last page for its size; a short last page and a page past the end.
  - Caching (`tests/Feature/NpiRegistryCacheTest.php`). Done: the same search and page from the cache; the same search typed differently shares it; a clamped page shares it; a different page or search asks CMS again; each page size and each matching mode (exact or not) has its own entries; kept 59 minutes, gone after 61; a server error and an API error are not cached.
  - Each test sets its own `Http::fake()`, because a later fake for the same URL doesn't replace an earlier one; the first match wins.
- **Provider:**
  - Individual and organization names. Done: middle name and credential ("DREW LEE TESTER, PharmD"), prefix only in the full name, the `"--"` suffix ignored, and an organization named by its organization name, not its authorized official.
  - Authorized official not used as the name.
  - `"--"` placeholders treated as empty.
  - Details fields (`tests/Unit/ProviderDetailsTest.php`). Done: codes as words, dates as given, certification date when present, organization subpart and authorized official, and unknown codes kept as given.
  - Match note (`tests/Unit/MatchNoteTest.php`). Done: mailing match, no note when the primary matched or no address was searched, secondary preferred over mailing, each address type, city case and wildcard, ZIP by first digits, every field on the same address, the city by its start unless exact, an exact search's note, and no note when the provider has no other address.
  - Addresses picked by `address_purpose`. Done: mailing listed first, practice listed first, secondary only from `practiceLocations`, none when the list is empty, and a record with no addresses at all.
  - Lists (`tests/Unit/ProviderListsTest.php`, using the hand-made fake `sample-hospice-with-lists.json` with real field names). Done: primary taxonomy by its flag when listed second, all taxonomies in CMS order, fallback to the first, none at all; organization other names and an individual's former name; a full endpoint and a sparse one with missing and empty fields; no other names or endpoints.
  - Other identifiers (A10). Done: a Medicaid number and an Other with its named issuer, in CMS's order; the fallbacks for the issuer; entries without a number, non-object entries and `"--"` skipped; none at all. Hand-made records written in the test, with field names from the API page, since no real record has any.
  - Details panel (`tests/Feature/SearchResultsTest.php`). Done: an expanded provider with identifiers shows the "Other identifiers" table with its values; one without them doesn't show the heading.
  - Address formatting (`tests/Unit/AddressTest.php`). Done: ZIP+4 dash, the display line, phone and fax dashes, no fax, the Google Maps link, a 5-digit ZIP, and a foreign address.
  - Missing fields.
- **Validation rules:**
  - Done: hostile values rejected in all four name and city fields; real names and places accepted; NPI exactly 10 digits; ZIP shapes, including wildcards and ZIP+4 with a dash; state, provider type and address type only from the config lists (every state checked).
  - Done: at least one real field (each real field alone passes; state, provider type, address type and exact matches alone fail); mixing person and organization fields, with matching combinations accepted; exact matches only `1`, and accepted with any field.
  - The "accepts both provider types" test checks the types alongside a taxonomy, not a last name, since a last name now conflicts with Organization. The rejection of that combination has its own test.
  - Done: taxonomy description has only a 200-character limit; its characters are left to the API.
  - Messages (`tests/Feature/SearchCriteriaMessagesTest.php`). Done: the exact wording for each of 18 problems, one message per field, and validation of the cleaned input (Muñoz passes as Munoz).
  - The move to rule classes kept every existing rules, form and `SearchCriteria` test unchanged and passing, which shows it didn't change what's accepted or rejected.
- **Search form** (`tests/Feature/SearchFormTest.php`). Done:
  - `/` shows the form; a valid search redirects to `/results` with the cleaned criteria in the URL and no call to CMS; exact matches only goes as `exact=1`, starts unchecked, and stays checked when the provider type changes.
  - An empty form gets the error at the top; field errors appear next to their fields; the person-and-organization conflict goes on organization name; old errors are cleared before checking again.
  - Changing the provider type clears and hides the fields that no longer apply; More filters opens when one of its fields has a value.
  - Results per page: the select starts at 50 and each option's value is its number; the choice goes into the results URL as `per_page`, is filled in from the URL, and 75 is rejected on the field.
  - `/?…` fills the form in, cleaned the same way; unknown and non-text values are ignored; a `<script>` in the URL comes out escaped; Clear resets every field and error.
  - Seven of these tests passed before the code was written, because the prototype already had that behavior. Mutation testing confirmed they catch a broken version, and found two gaps (stale errors, More filters opening), now covered.
  - **Accepted mutation survivors:** the properties' defaults and `#[Url]` settings ("uncovered" for the same class-loading reason as constants; the defaults are replaced in `mount()`, and `except:` only affects the address bar in the browser); `navigate: true` on the redirect (a smoother page switch in the browser, same target); a missing `exact` in the URL (unchecked either way).
- **Results page** (`tests/Feature/SearchResultsTest.php`). Done:
  - Searches with the URL's criteria and shows 50 with the right heading and the summary in words; ignores non-search URL values; an invalid URL shows the errors with Modify search and makes no call to CMS; a request that tries to change the locked criteria is rejected.
  - The page from the URL (and clamped to 1–24); Next and Previous, one page at a time, with page 1 coming back from the cache; no going before 1 or past 24; Next only after a full page and before page 24 ("maximum 1,200" there); Previous disabled on page 1 only; a short page; "No providers found" and "No more results"; a scroll to the results after a page change.
  - Expanding a row shows its details without calling CMS; several rows can be open at once; a foreign NPI is ignored; open rows close on a page change; the match note appears; other identifiers show when a record has them and their section is hidden when it doesn't.
  - Page size: page 2 at 100 per page shows "Results 101 – 200" with Next; page 20 at 100 per page becomes page 12, the last, with "(maximum 1,200)"; an invalid `per_page` shows its error and makes no call; Modify search keeps `per_page`.
  - Past row 1,000: page 22 shows "Results 1,051 – 1,100" with its own rows, not page 21's (A1).
  - Exact matches only: the summary says so, values go out as typed, and Modify search keeps `exact=1`.
  - CMS failures and CMS's own errors about the search show their friendly messages.
  - Search text from the URL comes out escaped; Modify search links to the form with the same search.
  - Seven tests passed before the code was written, on prototype behavior. Mutation testing confirmed they catch a broken version and found four gaps (Previous going back exactly one page, several open rows, Previous disabled on page 1, the scroll), now covered.
  - **Accepted mutation survivors:** the "from" number on an empty page (never shown; the empty message is); remembering the page within one request (without it the second load comes from the cache, so no extra call); the properties' defaults and `#[Url]` settings ("uncovered" for the class-loading reason; `history` and `except` only affect the address bar and Back button, checked by hand in the browser).
- **Browser tests** (`tests/Browser/SearchJourneyTest.php`, added Oct 31, 2026): a real Chromium driven by Pest's browser plugin (`pestphp/pest-plugin-browser`, Playwright pinned to 1.63.0), with CMS faked by `fakeCmsWithRows()` as in the other tests.
  - **What they cover, and only that:** what server-side tests can't see, because it happens in the browser's JavaScript. Searching from the form and paging with Next and Previous, with the address bar following; the browser's Back button going back one page, not out of the results (`#[Url(history: true)]`); the page-size select sending its value; clicking an NPI to open its details and Close to shut them (`aria-expanded`); the scroll back to the results after Next at the bottom; phone width; and no JavaScript errors or console messages on the form and results.
  - **Why so few:** they're slower and depend on the page's markup, so everything a server-side test can check stays in the feature tests. These replace the checks that were done by hand in the browser.
  - **Each one catches a real break:** checked by breaking the app on purpose, one way at a time (Back skipping every page, no scroll, the NPI click doing nothing, the page-size options losing their values, Next doing nothing, a JavaScript error), and seeing the matching test fail.
  - **Run in CI** with the rest of the suite (`php artisan test` includes the Browser suite); CI installs Chromium, and uploads the screenshots of any failed browser test.
  - **No Playwright server is left running after a run.** The plugin starts Playwright's server with `sh -c` and, when the run ends, stops the shell but not the Node server under it, so every run used to leave one behind. A hook in `tests/Pest.php` (`stopLeftoverPlaywrightServers()`) runs when the test process exits and stops this project's servers whose shell is gone; a server another run is still using keeps its shell, so it's left alone. The server ignores a first SIGTERM while the test process is exiting, so the hook sends a second one a moment later. Checked: nothing left after `vendor/bin/pest` or `php artisan test`, no stray Chromium, and a server still in use survives. **Why not fix the plugin:** the real fix is one word (`exec` before the command in the plugin's `ServerManager`), but that belongs upstream; the hook can be removed once the plugin is fixed.
  - **Buttons are found by text within the button** (`button:has-text("Next")`), not by their exact text: the pager's buttons also hold an arrow, and the NPI and Close buttons hold screen-reader text.
- **Live tests** (`tests/Feature/LiveNpiRegistryTest.php`, the `live` group): the only tests that call the real API. `phpunit.xml` excludes the group, so normal runs and CI never call CMS; run them on purpose with `php artisan test --group=live`.
  - They check the **shape** the fixtures copy: every record has the expected fields, a 10-digit NPI starting with 1 or 2, a type of NPI-1 or NPI-2, exactly one LOCATION and one MAILING address, and a true/false `primary` on every taxonomy; a rejected search comes back as HTTP 200 with an `Errors` list (`field` and `number`); a search runs end to end through `NpiRegistry`; and the unknown-specialty error becomes the plain message.
  - They assert no names or other personal values and store nothing, so real data never lands in the repo.
  - Pages past row 1,000 (A1): page 22 of City: Orange continues from page 21 without repeating it, and matches the real API's rows from 1,001 on.
  - **Why:** the fixtures are fake people with a real structure. If CMS changes that structure, these fail, instead of the fixtures quietly drifting from reality. Passed on Oct 31, 2026 (5 tests, 723 checks).

## Out of scope

- Authentication.
- A database. There's nothing to store: searches live in the URL, and results in the one-hour file cache (see `NpiRegistry`).
- Exporting results.
- Country search (`country_code`). The spec's field list doesn't include it, BetterRX's users search U.S. providers, and doing it properly means a 240-country list that hides State for other countries (the API only accepts U.S. state codes, and only allows Country alone when it isn't US). The State select is labeled "State (U.S.)" to make this clear.
- Searching by authorized official name (`name_purpose=AO`).
- **Why:** none of these are in the spec, and they'd add surface area to explain and test without helping someone find a provider.
