# Structure is enforced by PHPStan rules

The structure refactor (spec #51) moved business rules into a Service layer, put enums in `app/Enums`, and grouped the rest by kind. Nothing checked that layout, so the next change could move a rule back into a controller or import a model into `app/Support`, and no build would fail. We enforce it in the static analysis step that CI already runs, with custom PHPStan rules in `lint/PHPStan`.

The folder table, the service areas, the layer imports and the controller bans live in `lint/PHPStan/Structure.php`. The rules are not in the test suite, because the testing guidance is to check behaviour rather than folder layout. Deptrac was the other option. It works on class dependencies, so it cannot see method calls such as `lockForUpdate()` or the hour checks that controllers must not use. The hour rules cover `if`, `elseif`, ternaries, `switch` and `match`.

Main had no violations when the lint landed, so there is no baseline. If a later rule finds violations that already exist, they are listed in a baseline file that `phpstan.neon` includes. Each fix lands in its own PR and removes its entry, so the baseline shrinks to nothing, and the file is deleted once it is empty. A new violation fails CI.

The rules see `use` imports, grouped ones included, not class names written inline with a leading backslash, so an inline `\App\Http\...` reference is not caught. Changing a rule or a table in `Structure.php` means updating this ADR.
