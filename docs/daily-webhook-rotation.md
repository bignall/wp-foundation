# Daily jobs, webhooks and rotation

Three small pieces for plugins that post or send something on a schedule.

## DailyJob: once a day at a set time

```php
use Bignall\WPFoundation\Schedule\DailyJob;

$job = new DailyJob(
	'acme_daily',                                   // Hook and option prefix.
	fn () => (string) Acme\Settings::get( 'time' ), // "HH:MM", site timezone.
	fn ( string $day ) => Acme\Social::postDaily( $day )
);
$job->register();

Plugin::create( __FILE__ )->cron( $job->checkHook(), 'hourly' ); // Backup check for quiet sites.
```

- Every request checks cheaply whether today's run is due (the time has passed and it hasn't run
  today). If it is, the run is queued on WP-Cron, so no visitor waits for it.
- A lock stops two requests running it at once. The day is recorded before the task runs, so a
  failing task isn't repeated all day: retry inside the task if you need to.
- `due()` returns today's date when due, `lastDay()` the last day it ran, `reset()` lets it run
  again today (for "run now" buttons). A time that isn't `HH:MM` counts as `09:00`.

## Webhook: signed JSON

```php
use Bignall\WPFoundation\Http\Webhook;

$result = Webhook::send( $url, [ 'title' => 'Hello' ], $secret, 'X-Acme-Signature' );
// [ 'ok' => true, 'code' => 200, 'message' => 'The webhook accepted it.' ]
```

The signature header is `sha256=` followed by the HMAC-SHA256 of the raw body, keyed with the
secret. Receivers can check it with `Webhook::verify( $body, $header, $secret )`. Requests go
through `wp_safe_remote_post()`.

## Rotation: what to feature next

```php
use Bignall\WPFoundation\Content\Rotation;

$next = Rotation::pick( $candidate_ids, $last_shared_by_id, avoidDays: 30 );
```

Never-shared candidates come first, in the order given. After that, the one shared longest ago,
as long as that was at least `avoidDays` ago; `null` when everything was shared too recently.
