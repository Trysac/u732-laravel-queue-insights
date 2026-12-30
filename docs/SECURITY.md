# Security

## Threat Model

Defended:

- The package reads only `uuid`, `createdAt` and `delay` from the job payload. The payload itself is never stored; only the job UUID, or the job ID when the UUID is empty, is persisted.
- `job_uuid`, `job_class`, `queue` and `exception_class` are cut to 255 characters. `exception_message` is cut to 200 characters, and invalid UTF-8 is scrubbed with `mb_scrub` before storage.
- Recording errors are caught: if the table is missing or the insert fails, the package logs one warning (`Failed to record queue job insight: ...`) and the job continues.
- `Insights::prune(int $days)` deletes records with `created_at` older than the given number of days and throws `InvalidArgumentException` when the number is negative.

Not defended:

- Exception messages are stored verbatim up to 200 characters. If an application puts secrets into an exception message, those characters are stored.
- The package does not redact, encrypt or authenticate the `queue_insights_jobs` table. Access control is whatever the application's database permissions provide.
- The package does not limit how many records accumulate; retention depends on the application calling `prune()`.
- An attempt whose worker is killed from outside leaves no record.
- The package does not inspect the rest of the job payload or validate job payload contents beyond casting the numeric fields it reads.

## Recommended Practices

- Restrict access to the `queue_insights_jobs` table to trusted administrators.
- Keep secrets out of exception messages; redact them in application code before throwing.
- Schedule `Insights::prune(30)` or another retention period to limit stored records.
- Monitor the warning log (`Failed to record queue job insight: ...`) if the table is unavailable or inserts fail.
