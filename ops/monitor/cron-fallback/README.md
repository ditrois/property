# Read-only health-monitor clock

This Worker only starts the fixed private health workflow when no active or
recent successful check exists. It is not an application deployment, issue-task
or social-posting scheduler. It verifies the immutable private repository ID,
then uses its verified current name and stable workflow ID on canonical Actions
routes. Wrong identity, stale slots and unavailable state fail closed.

The existing cron, concurrency and alert deduplication remain unchanged.
Run `node --test worker.test.mjs` with Node 24+ before deployment. Select the
existing Cloudflare account externally; never commit credentials. Preserve the
existing repository-limited `GITHUB_MONITOR_TOKEN` binding and deploy with
`wrangler deploy --config wrangler.jsonc --keep-vars`. Publishing code does not
test a positive outage alert. Verify an actual natural tick after deployment.
