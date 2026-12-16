# Publishing at a date

## Request for publishing

The form of a request has a switch "Publish automatically" and a "Requested publish date", which is required while the switch is on. A date that is not in the future is refused when the request is submitted. The date picker of the form disables past days and marks an earlier value, when the core supports the `min` param of the date field.

* Once the request is approved, the publish is scheduled for that date, for the user who gives the last approval or runs the last check, and only if that user has the permission `live`. A check that runs on a messenger worker has no user, so it schedules and publishes nothing.
* Until the date the content can only be published through the task.
* If the date has passed by the approval, no task is scheduled and the approval publishes the content at once. The approving user needs what "Publish" needs after an approval.
* If that publish is refused for a missing permission or by a pre-validator, the approval stands and "Publish" stays available. Any other error fails the approval, for example a shadow locale whose source locale is not published.
* Cancelling the request, a rejection that takes back its approval or publishing the content by hand aborts the task. It stays in the list with the status aborted.
* The action "Schedule publishing" in the footer of the review overlay schedules the publish by hand.
* While the request is not approved, users with `live` get "Bypass review and schedule publishing" instead (reviewers who decided read "Schedule publishing"). It schedules the publish without the approvals, because a future date replaces the plain bypass. The task settles the request as bypassed when it publishes.
* Scheduling dispatches the domain event `PublishAtScheduledEvent` of the type `publish_scheduled`.

## Save dropdown

Pages, articles and snippets have one more entry for users with the permissions `add` on the tasks and `live` on the content.

* "Schedule publishing…" saves the content and schedules its publish. It also needs `edit`.
* Planning again with a future date replaces the planned publish task of the content.
* A date in the past publishes at once. A task that is already planned stays.

## Pre-validators

The pre-validators of the workflow run when a publish task of a page, article or snippet is created or changed through the task API. They do not run again when the task runs, so a draft that is changed afterwards is published unchecked.
