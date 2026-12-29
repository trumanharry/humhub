# Anonymous Posts

Lets members post, comment and reply without showing their name, in spaces which allow it.

## Setup

1. Enable the module under *Administration → Modules*.
2. Enable it in each space which should allow anonymous posts (*Space → Modules*). Members then get a
   "Post anonymously" / "Comment anonymously" checkbox.
3. Optional, for a dedicated space: open the module configuration in the space and turn on
   *Make every new post and comment in this space anonymous*.

## Who can see what

- **Members, moderators and space administrators** see "Anonymous Member".
- **Authors** can edit and delete their own anonymous entries, and get notified about answers.
- **System administrators** can use *Look up author* in the menu of an entry. They have to give a reason.
  Administrator, time, entry and reason are logged. The log is shown in the module configuration and never
  names the author.
- The forms tell members that administrators can look up authors and that lookups are logged.

## How it works

Entries are saved under a shared, deactivated account, so streams, notifications, e-mails, activities, search
and other modules do not know the real author. The table `anonymous_posts_author` holds the link to the author.

If an entry should be anonymous but cannot be, it is refused instead of being posted with the author's name.

## Limits

- Only posts, comments and replies are covered, not polls, wiki pages, files or likes.
- All anonymous members share one name, so readers cannot tell them apart.
- Anonymous posts cannot be saved as drafts or scheduled.
- The contents can identify an author: writing style, file names, photo metadata. In small spaces also the
  time of a post and who was online.
- People with access to the database or the server logs can identify authors without a log entry.
- Administrators who impersonate a member cannot manage or create anonymous entries, but see the member's
  notifications, which include answers to anonymous posts.
- The option "Send a notification to author" when an administrator deletes an anonymous entry has no effect.
- The core setting `showDeactivatedUserContent` of the stream module has to stay enabled (default).
- Do not delete the "Anonymous" account. The module blocks this only while it is enabled.

## Disabling the module

Existing entries stay anonymous. The author links and the lookup log are kept on purpose, so that disabling
the module does not erase the log. While it is disabled, authors cannot edit their entries.

To remove the data for good, drop the tables `anonymous_posts_author` and `anonymous_posts_lookup` and delete
the row `m261229_000000_initial` from the table `migration`.
