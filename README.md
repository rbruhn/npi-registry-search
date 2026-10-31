# NPI Registry Search

Search the CMS [NPI Registry](https://npiregistry.cms.hhs.gov/) by first name, last name, NPI number, taxonomy description, city, state and ZIP, page through the results, and open any provider's details without leaving the list.

Laravel 13, Livewire 4, Tailwind 4, Pest 5. Every call to the NPI Registry API is made by the backend. The design, with the reason for each decision, is in [PLAN.md](PLAN.md).

## What it does

- **Search** (`/`): the required fields, plus provider type, organization name, address type and an exact-first-name option. Input is checked against the API's documented rules before anything is sent, with a plain message next to each field.
- **Results** (`/results?…`): 50 providers per page with Previous and Next, up to the API's limit of 1,200. The search and page are in the URL, so refresh, Back and shared links all work.
- **Provider details**: clicking an NPI opens the provider's details under its row (addresses, taxonomies and licenses, other names, electronic addresses for records exchange) and closing them leaves you where you were. Each panel links to the provider's official registry page.
- **Match note**: when a search matched a provider's mailing or secondary address rather than their primary practice address, the row says so, instead of showing an address that seems unrelated to the search.

## Requirements

- PHP 8.5 with the `curl` and `mbstring` extensions
- Composer 2
- Node 24 and npm
- Chromium for the browser tests, installed by `composer setup` through Playwright
- No database: nothing is stored except a one-hour cache of API responses, kept in files.

## Setup

```bash
git clone https://github.com/rbruhn/npi-registry-search.git
cd npi-registry-search
composer setup
```

`composer setup` installs the PHP and JavaScript dependencies, creates `.env` from `.env.example`, generates the app key, builds the front-end assets and installs Chromium for the browser tests. On Linux, Chromium may also need system libraries: `npx playwright install-deps chromium` adds them (it uses `sudo`).

## Running

```bash
php artisan serve
```

Then open http://localhost:8000. For live reloading of the front end while working on it, run `composer run dev` instead.

## Tests

```bash
php artisan test
```

The suite never calls the real API: the NPI Registry is faked with fixture files that copy the exact structure of real responses but contain fake people (fake NPIs start with 9, which no real NPI does).

It includes a few browser tests (`tests/Browser`), which drive a real Chromium through Pest's browser plugin to check what only a browser can show: the address bar and Back button while paging, clicking a provider open, scrolling and JavaScript errors. CMS is faked for them too. A failed browser test saves a screenshot in `tests/Browser/Screenshots`; `vendor/bin/pest tests/Browser --headed` shows the browser while they run. Each run leaves a Playwright server process running (the plugin's behavior); `pkill -f "playwright run-server"` stops them.

```bash
php artisan test --group=live
```

A small separate group calls the real API to check that its responses still have the structure the fixtures copy. It's excluded from the normal run and from CI.

```bash
vendor/bin/pest --mutate
```

Mutation testing (needs a coverage driver such as PCOV or Xdebug) checks that the tests catch deliberate bugs in the code. Each test file names the classes it tests with `covers()`, and the run mutates those classes; add `--everything` to mutate every class in `app/`. The results, and the survivors accepted as harmless, are recorded in PLAN.md.

## How the code is organized

| Where | What |
|---|---|
| `app/Npi/NpiRegistry.php` | The only class that calls the API: builds the request, handles errors and retries, caches results |
| `app/Npi/Data/SearchCriteria.php` | Cleans, validates and translates a search; the one place that decides what reaches the API |
| `app/Npi/Data/Provider.php` and siblings | One API record turned into what the pages show |
| `app/Npi/Rules/` | Validation rules for NPI numbers, ZIP codes and name or city text |
| `app/Livewire/` | The search form and results pages |
| `resources/views/components/` | Blade components for the form, results, rows and provider details |

## Key decisions

Each is explained in full in [PLAN.md](PLAN.md).

- **The search goes in the URL.** Refresh, Back, bookmarks and shared links all work, which the official registry's search does not. NPI data is public; a search involving patient data would never go in a URL.
- **Previous and Next, not page numbers.** The API returns no total count, so "page 3 of 17" isn't possible without fetching everything.
- **Details open under the row.** Every search result already holds the whole provider record, so opening details makes no extra request. The official provider page can't be embedded (it forbids framing), so it's linked instead.
- **Addresses are picked by their label, never their position.** The API's documentation says the practice address is always listed first; across 884 real records it was second 71% of the time.
- **Validation mirrors the API's documented rules,** so users get a clear message instead of a wasted request. Accented letters, which the API rejects, are converted (Muñoz is searched as Munoz). Taxonomy text is left to the API, which checks it against the official list.
- **Failures are handled, not cached.** API errors appear next to the field they're about; a slow connection is retried, a busy or failing server is not; results are cached for an hour, because the API is rate-limited, and failures are never cached.
- **Test data has the API's real structure and fake people.** NPI data is public, but copying real providers' names, addresses and phone numbers into a repository isn't needed to test the code.
