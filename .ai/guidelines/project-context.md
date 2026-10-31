# Project Context (NPI Registry Search)

A Laravel 13 + Livewire 4 app that searches the CMS NPI Registry API (`https://npiregistry.cms.hhs.gov/api/?version=2.1`) and lists providers. `PLAN.md` is the design; read it before changing behavior, and keep its "Why" notes current when a decision changes.

## Pages
- `/` (`SearchForm`, route name `search`): the form only. A valid search redirects to `/results` with the criteria in the query string.
- `/results` (`SearchResults`): the results only, 50 per page, Previous/Next, expandable rows for provider details. The criteria come from the URL and are `#[Locked]`; `page` is `#[Url(history: true)]` and clamped to 1–24.

## Rules
- Everything about the NPI API lives in `app/Npi/`: `NpiRegistry` (the service) and `NpiRegistryException`, with readonly value classes `SearchCriteria` and `Provider` in `app/Npi/Data/`.
- All calls to CMS go through `App\Npi\NpiRegistry`, never from the browser or a component directly.
- Only whitelisted API parameters are sent, built by `SearchCriteria::toQuery()`. Never build the API URL by hand.
- Validation rules live in `SearchCriteria::rules()` and are shared by the form and the results URL.
- The API has no total count: `result_count` is the rows on this page. `limit` max 200, `skip` max 1000, so 1,200 results at most.
- API errors arrive as HTTP 200 with an `Errors` array. Check for it on every response.
- Pick addresses by `address_purpose` (LOCATION, MAILING), never by array position; the docs' ordering is wrong.
- Treat the placeholder `"--"` as empty. Any field may be missing.
- Provider details come from the search result already loaded. Expanding a row must not call CMS.
- Responses are cached for 1 hour; CMS rate-limits queries per hour.
- Don't store provider lists in public Livewire properties; render them from the cache.
- Escape all output with `{{ }}`; never `{!! !!}`.
- NPI data is public, which is why search criteria may go in URLs. Never put patient data (PHI) in a URL.

## Tests
- Pest. `Http::preventStrayRequests()` in every test; fake CMS with fixture JSON in `tests/Fixtures/npi/`.
- Fixtures have the real API's structure but fake people: never put a real provider's name, address, phone, license or NPI in a fixture, test or doc. To capture a new API shape, take a real response and replace those values (fake NPIs start with 9, which no real NPI does; phones use 555-01xx), keeping every field, the order and the quirks exactly as CMS sent them.
- Prefer feature tests that describe behavior: drive the pages with `Livewire::test()` and fake only the HTTP boundary with `Http::fake()`. Never mock `NpiRegistry`, `SearchCriteria` or `Provider` in page tests; the real code path must run.
- Write the failing test first, confirm it fails for the right reason, then write the code.
- While working, run the narrowest test (`php artisan test --filter=...`). Run the full suite before every commit.

### Never weaken a test to get green
- Never change a test, an assertion or a fixture to make code pass without asking first and saying why.
- That includes: loosening an assertion (exact value to `toContain`, count to `not->toBeEmpty`), mocking the thing under test, adding `skip()`/`markTestSkipped`/`todo()`, deleting a test, or editing a fixture so it matches the code instead of the real API.
- When a diff touches `tests/`, list those changes separately so they get their own review.

### No tautological tests
- Expected values come from the fixture or are written out literally (`'Matched on mailing address: Tallahassee, FL'`), never computed with the same logic as the code under test.
- Don't assert only what a fake or mock was told to return; assert what the user sees or what was sent to CMS.

### Mutation testing
- Critical logic gets mutation testing: `SearchCriteria` (parameter whitelist, validation rules), `Provider` (display names, picking addresses by `address_purpose`, the match note), and page clamping in `NpiRegistry` and `SearchResults`.
- Mark those tests with `->covers(...)` and run `vendor/bin/pest --mutate`. Add tests for surviving mutants that represent real behavior.

### Live API
- The live API test is in the `live` group and skipped by default: `php artisan test --group=live`.
