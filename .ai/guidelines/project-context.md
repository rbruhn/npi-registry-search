# Project Context (NPI Registry Search)

A Laravel 13 + Livewire 4 app that searches the CMS NPI Registry API (`https://npiregistry.cms.hhs.gov/api/?version=2.1`) and lists providers. `PLAN.md` is the design; read it before changing behavior, and keep its "Why" notes current when a decision changes.

## Pages
- `/search` (`SearchForm`): the form only. A valid search redirects to `/results` with the criteria in the query string. `/` redirects here.
- `/results` (`SearchResults`): the results only, 50 per page, Previous/Next, expandable rows for provider details. The criteria come from the URL and are `#[Locked]`; `page` is `#[Url(history: true)]` and clamped to 1–24.

## Rules
- All calls to CMS go through `App\Services\NpiRegistry`, never from the browser or a component directly.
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
- Pest. `Http::preventStrayRequests()` in every test; fake CMS with fixture JSON from real responses in `tests/Fixtures/npi/`.
- Write the failing test first, then the code. Don't change a test to make code pass without saying so.
- The live API test is in the `live` group and skipped by default: `php artisan test --group=live`.
