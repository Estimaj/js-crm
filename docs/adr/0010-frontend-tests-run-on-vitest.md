# Frontend unit tests run on Vitest

The frontend had no unit tests. Issue [Estimaj/js-crm#323](https://github.com/Estimaj/js-crm/issues/323) ruled out a JavaScript test runner in its acceptance criteria, and the tech-debt entries for the client search and duplicate warning rules gave that as the reason to leave those rules untested. The project owner has since chosen a test layer. This record keeps that choice, because the issue is closed and nothing else in the repo says why the runner is there.

Vitest runs the unit tests through `npm run test`, which CI runs in the frontend job of `lint.yml`. Vitest reads `vite.config.js`, so the tests share the app's Vite settings and no second config is needed. Tests run on plain Node by default. A component or hook test that needs a DOM opts into jsdom for its own file, with a `// @vitest-environment jsdom` comment at the top, and renders with `@testing-library/react`. jsdom and Testing Library are dev dependencies.

Jest would need its own TypeScript transform and a second config that repeats the Vite settings. The built-in `node:test` runner cannot load JSX, so it cannot test a `.tsx` component.

Consequences:

- The unit tests do not replace the Dusk browser tests, which still check the screens in a real browser.
- A test that touches `document` or `window` without the jsdom comment fails, because plain Node has no DOM.
- Changing the runner would mean changing `vite.config.js`, the imports in every test file and this record.
