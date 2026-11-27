# Code is English, UI is Portuguese

The salon's staff use the app in European Portuguese, so the screens are in Portuguese. The code is not. [Estimaj/js-crm#7](https://github.com/Estimaj/js-crm/issues/7) decided that the code, the database and the glossary stay in English, and that each glossary term gives its Portuguese word beside it. That decision lived only in the issue. A later review found six controllers, their routes, the React pages and some tests named in Portuguese, and nothing checked the rule.

Class, method, variable, route, URL, file, table and test names are English. Screen text, enum labels and the Portuguese words in the glossary stay Portuguese. Screen text is written directly in the components, with no translation layer. The one exception is Laravel's own `lang/pt_PT` files, which Laravel looks up with `__()`.

NIF stays Portuguese in code. It is the Portuguese tax number, and it has no English translation. Any other Portuguese name in code needs a change to this record.

The rule is enforced by review and by this record. A PHPStan rule with a list of Portuguese words was considered, but the list would flag ordinary English words such as "total", and it would need upkeep for every new word.

Existing Portuguese names are renamed one area at a time, each in its own pull request, with the tests green at every step.
