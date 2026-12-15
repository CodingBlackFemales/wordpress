# File Access rules

PublishPress Permissions Pro's File Access module routes requests for protected uploads through WordPress. Apache rules are written to the uploads directory's `.htaccess` file. Nginx integration requires the configured server rules to be included and loaded by Nginx. WordPress checks the current user's permissions before serving a protected file.

The generated rules do not contain per-file access keys. Protected uploads are authorized by WordPress on each request. The reset key for signing external maintenance requests is a separate credential.

A full rebuild discovers protected attachments and their file variants, then publishes the generated rules and their ownership map. On supported single-site Apache installations, incremental updates can use the saved attachment inventory to update rules for one post while retaining unrelated rules. An initial full rebuild creates the inventory.

## Upload names

When incremental updates are enabled on single-site Apache, standard uploads use a random stored basename and keep their validated extension. WordPress uses the resulting filename for its normal media URLs. Upload workflows that supply their own naming callback retain that callback. Random names reduce guessing while rules are being updated. Anyone with the URL can still request the file until a protective rule is active.

## WP-CLI

Run these commands with File Access enabled:

```sh
wp presspermit file-access rebuild --url=https://example.com
wp presspermit file-access rebuild --url=https://example.com --post=123
wp presspermit file-access rebuild --url=https://example.com --post=123 --incremental
```

The first command rebuilds rules for the selected site. Use `--url` to select a site on multisite. The second updates a post's attachments when incremental updates are enabled. The third forces incremental mode for that post even when the setting is disabled. Both scoped commands require a current ownership inventory and a supported configuration. Use a full CLI rebuild if the scoped command reports that it cannot update the rules. WP-CLI is the preferred method for rebuilds that exceed the web execution budget.

## Queue a rebuild over HTTPS

Use the site's `presspermit_file_filtering_regen_key` option as the HMAC secret. File Access initializes the key when its settings screen loads. A site administrator can retrieve the existing value in a private terminal with `wp option get presspermit_file_filtering_regen_key` (add `--url` on multisite). Store it securely in the job runner. Do not put it in the URL or in logs.

Send an HTTP POST to the target site's WordPress front controller, for example `https://example.com/index.php?action=presspermit-expire-file-rules`. Use a fresh signature for every request:

| Header | Value |
| --- | --- |
| `X-PP-Timestamp` | Unix timestamp in seconds, within five minutes of the site's clock |
| `X-PP-Nonce` | Fresh random 32-character lowercase hexadecimal string |
| `X-PP-Signature` | Lowercase hexadecimal HMAC-SHA256 digest |

The signed bytes are the timestamp, a newline, the nonce, a newline, and the literal action `presspermit-expire-file-rules`. Do not append a final newline. Use the reset key string as supplied, without hex decoding it. Send the request without WordPress login cookies when using the HMAC headers.

An accepted request returns HTTP 202 with JSON containing `job_id` and `status: queued`. The ID identifies an attempt for the selected site, including on multisite. A scheduling failure returns HTTP 503. An accepted response confirms scheduling only. WP-Cron must run for the rebuild to start, and its worker still uses the same time and memory safeguards. A failed attempt is logged with its job ID. Integrations running inside WordPress can listen to `presspermit_external_file_rules_rebuild_completed`, which receives the job ID and a success boolean. Use WP-CLI for a site whose full rebuild exceeds the worker's budget.

Queued jobs retry twice at five-minute intervals after an unsuccessful attempt. Recent job status is available on the selected site through `wp transient get presspermit_file_job_<job_id> --format=json`. Rebuilds that consistently exceed the cron budget should be run through WP-CLI. After writing Nginx rules, validate the server configuration and reload Nginx to apply it.
