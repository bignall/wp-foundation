# Hooks reference

`{prefix}` is the plugin's prefix, e.g. `acme_bookings`.

## Actions

| Hook | Arguments | Fires |
| --- | --- | --- |
| `{prefix}_ready` | `Plugin $plugin` | After requirements pass and upgrades run, after `onReady()` callbacks. |
| `{prefix}_activated` | `Plugin $plugin, bool $firstTime` | After activation on a site. |
| `{prefix}_deactivated` | `Plugin $plugin` | After deactivation on a site. |
| `{prefix}_upgraded` | `string $from, string $to, Plugin $plugin` | After an upgrade on a site. |
| `{prefix}_uninstalled` | `Plugin $plugin` | After data has been removed from every site. |
| `{prefix}_migration_failed` | `Throwable $e, Migration $migration, Plugin $plugin` | When a migration throws. |
| `{prefix}_deactivation_feedback` | `Feedback $feedback, Plugin $plugin` | After a survey response is handled. |
| `{prefix}_deactivation_feedback_failed` | `Throwable $e, FeedbackHandler $handler, Plugin $plugin` | When a feedback handler throws. |
| `{prefix}_registered` | `Registration $registration, Plugin $plugin` | After a user registers through the [support box](support.md). |

## Filters

| Hook | Value | Purpose |
| --- | --- | --- |
| `{prefix}_delete_data_on_uninstall` | `bool` | Final say on whether uninstall deletes data. |
| `{prefix}_network_site_ids` | `list<int>` | Sites a network-wide operation runs on. |
| `{prefix}_deactivation_reasons` | `list<Reason>` | Survey reasons. |
| `{prefix}_show_deactivation_survey` | `bool` | Whether to show the survey. |
| `{prefix}_deactivation_feedback_request` | `array` | `wp_remote_post()` arguments used by `RemoteHandler`. |
| `{prefix}_show_support_box` | `bool`, `string $screenId` | Whether to show the [support box](support.md) on a screen. |
| `{prefix}_registration_request` | `array`, `Registration` | `wp_remote_post()` arguments used by `RemoteRegistrationHandler`. |
| `wp_foundation_share_links` | `array $links`, `string $url` | Share links shown by `ShareLinks`: key => `[ label, url ]`. Same name in prefixed copies. |
| `wp_foundation_seo_plugin` | `string $name` | Name an SEO plugin that writes its own share tags, so `ShareTags` prints nothing. |

## Options created by the framework

| Option | Contents |
| --- | --- |
| `{prefix}_version` | Installed version (per site). |
| `{prefix}_installed_at` | First install timestamp. |
| `{prefix}_upgrade_lock` | Present while an upgrade runs. |
| `{prefix}_upgrade_error` | Last migration error, cleared on success. |
| `{prefix}_flush_rewrite_rules` | Pending rewrite flush flag. |
| `{prefix}_deactivation_feedback` | Survey responses stored by `LocalHandler`. |
| `{prefix}_registration` | The [support box](support.md) registration, when the box has no group. |
| `wp_foundation_registration_{group}` | A registration shared by a group of plugins. Not deleted on uninstall. |

The flush flag is set by `Plugin::requestRewriteFlush()`, and by `->flushRewriteRules()` on
activation and upgrade.

## Transients

| Transient | Contents |
| --- | --- |
| `{prefix}_notices_{user id}` | [Flash notices](notices.md) waiting for that user. Expires after 10 minutes. |

All are deleted on uninstall when data deletion is enabled.
