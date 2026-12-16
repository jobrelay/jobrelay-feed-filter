# JobRelay Feed Filter

A WordPress plugin that skips or keeps jobs arriving from a JobRelay feed based on the value of one of their fields, so one feed (for example a shared Bullhorn account) can serve several websites.

Requires [JobRelay Connector](https://jobrelay.io). Version 1.9.6 or later is recommended, so jobs filtered out are also removed after a batched push.

## Which feeds it works with

It works with feeds that send many jobs at once: Bullhorn, Workable, JobAdder and XML feeds. It does not filter single job postings, for example from Broadbean.

## Settings

Go to **Settings > JobRelay Feed Filter**.

- **Filter jobs**: switches the filter on.
- **Field key**: the key of the field in the job data JobRelay sends, for example `customText10` for a Bullhorn custom field. Use a dot for nested fields, for example `address.state`. The JobRelay Data box on a job shows the keys sent. For Bullhorn, make sure the field is included in the integration's fields on JobRelay.
- **Mode**: skip jobs whose value is in the list, or only keep jobs whose value is in the list.
- **Values**: one per line. Matching ignores case, spaces at either end, and straight or curly quotes.

## How it works

The plugin hooks into the connector's `jobrelay_wpcon_job_data` filter and removes jobs before any are saved. Jobs that are filtered out are never added, and if they were added before, the connector removes them at the next sync.

For safety, nothing is filtered when the list of values is empty, or when no incoming job has the field at all (usually a wrong field key or a field that is not being sent), so a mistake cannot remove every job from the site.

## Filters

- `jobrelay_feed_filter_settings`: change the settings in code.
- `jobrelay_feed_filter_keep_job`: decide whether a single job is kept. Receives `$keep`, `$job` and `$settings`.

## Changelog

### 1.0.0 (16/12/2026)
- First release.
