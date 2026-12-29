# Task Board — Symfony + Twig + Stimulus + Turbo

Not every internal tool needs a SPA. This is a **server-rendered task manager**
in Symfony: Twig renders every screen, **Stimulus** adds small behaviours
(debounced live search, character counter, delete confirmation) and **Turbo**
Frames/Streams swap partial HTML back from the server. Create, edit inline,
complete, delete, search and filter — with **no full page reloads** and **no
JSON API**. It also degrades gracefully: with JavaScript off, the same forms
still work with classic redirects.

## How it works

| Piece | Design |
|---|---|
| Rendering | Twig templates + partials (`_row`, `_list`, `_form`, `_counters`); one source of HTML for full page, frame and stream responses |
| Live search / filter | Stimulus `search` controller debounces typing (250 ms) and submits a plain GET form into the `#task-list` Turbo Frame; the server re-renders only the list |
| Create | Symfony Form + validator constraints. Invalid input returns **422** with the form frame re-rendered and errors inline next to the field. Valid input returns a Turbo Stream: prepend the new row, replace the counters, reset the form |
| Complete / delete | POST forms with CSRF tokens; Turbo Stream replaces/removes the row and replaces the counters in the same response |
| Inline edit | The Edit link loads the edit form into the row's own Turbo Frame; saving streams the updated row back, invalid input returns 422 inside the frame |
| Stimulus | Three small controllers (`search`, `char_counter`, `confirm`), auto-registered by StimulusBundle, served through AssetMapper + importmap — no Node build step |
| Data | Doctrine ORM entity `Task` (title, project, priority, done, timestamps), SQLite locally, MySQL-ready via `DATABASE_URL` |

## Routes

```
GET  /                     board: counters, create form, search/filter, list
                           (Turbo-Frame: task-list  ->  only the list fragment)
POST /tasks                create   -> 422 + form frame | Turbo Stream | redirect
GET  /tasks/{id}           one row fragment (edit cancel target)
GET  /tasks/{id}/edit      inline edit form inside the row frame
POST /tasks/{id}/edit      save     -> 422 + edit frame | Turbo Stream | redirect
POST /tasks/{id}/toggle    complete/reopen -> Turbo Stream (row + counters)
POST /tasks/{id}/delete    delete   -> Turbo Stream (remove + counters)
```

## Run it

Requires PHP 8.2+ and Composer. SQLite is used locally; point `DATABASE_URL`
to MySQL in production (regenerate the migration for your platform).

```bash
cp .env.example .env        # set a real APP_SECRET
composer install            # also runs importmap:install (Stimulus + Turbo)
php bin/console doctrine:migrations:migrate
php bin/console app:seed-demo
php -S 127.0.0.1:8104 -t public
# open http://127.0.0.1:8104/
```

Try it: type in the search box (list filters as you type), switch All/Open/Done,
add a task with a 2-character title (inline 422 error, nothing else moves),
add a valid one (row + counters update), complete it, edit it inline, delete it.

## Tests

```bash
php vendor/bin/phpunit
```

10 functional tests, 57 assertions, against a real database: index with
counters and Stimulus wiring, live-search frame fragment, status filter,
create (redirect and Turbo Stream), 422 inline validation, toggle with
streamed counters, CSRF rejection, inline edit (valid + invalid) and delete.
CI runs the same suite on GitHub Actions.

## Honest limits

- **No authentication or multi-user support**: one shared board. A real
  deployment needs Symfony Security and per-user tasks.
- Creating a task while a search/filter is active prepends it to the visible
  list even if it would not match the filter; the counters are always exact.
  Re-running the current filter server-side would fix that cosmetic case.
- No pagination: fine for a board of dozens of tasks, not for thousands.
  The repository query is the single place to add it.
- Turbo Streams here are request/response only (no Mercure broadcasting), so
  other open tabs do not update live.
- The migration was generated for SQLite; regenerate it for MySQL.
- Search is a `LIKE` on title/project — no full-text index, by design at
  this scale.
