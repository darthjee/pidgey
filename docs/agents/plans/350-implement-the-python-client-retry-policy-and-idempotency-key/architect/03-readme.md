# Document retries in the README

In `clients/python/README.md`:

- Remove the note "`max_retries`, `retry_delay` and `retry_ambiguous` are validated but have no effect yet: this version makes one request per `send`."
- Give the option rows a meaning: `max_retries` is the number of retries after the first attempt (`0` turns them off); `retry_delay` is the first wait, doubled each time and capped at 8 s; `retry_ambiguous` also retries failures that may have delivered the message.
- Add a "Retries" section: what is retried by default (connection failures, `SMTP_CONNECTION_FAILED`, `SMTP_TEMPORARY_FAILURE`, `SMTP_TIMEOUT` when not ambiguous, an unknown `SMTP_*` on `503`/`504`), and what `retry_ambiguous=True` adds. Every attempt reuses the same `Idempotency-Key`, so a retry cannot send twice. The raised error is the last one, with `possibly_sent=True` if any attempt may have sent. There is no jitter.
- Add the worst-case duration paragraph: about 91.5 s with the defaults (3 × 30 s plus 0.5 s and 1 s of backoff), with the `PidgeyClient(..., timeout=10, total_timeout=25)` example that fits under gunicorn's default 30 s worker timeout. `total_timeout` stops a wait or an attempt that cannot fit.

Keep the README's style (it is the PyPI long description). Write no Django content: that is #351.

## Files to Change

- `clients/python/README.md`: the option meanings, the Retries section and the worst-case paragraph.
