# components/ui tracks the shadcn radix-vega style

`resources/js/components/ui` holds shadcn/ui primitives that the project copied in and edits in place. They followed shadcn's `default` style, which still wraps components in `React.forwardRef`. The project is on React 19, where a component takes `ref` as a plain prop. Issue [Estimaj/js-crm#499](https://github.com/Estimaj/js-crm/issues/499) weighed two options: stay on `default` and re-apply the ref-as-prop change after every sync, or move to a style that has no `forwardRef`. The project owner chose `radix-vega`, shadcn's Vega style built on Radix. It takes `ref` as a prop and marks each part with a `data-slot` attribute. `components.json` names it, so `shadcn add <component> --dry-run --diff` compares against it.

Vega's markup and classes differ from `default`, so the move changed how the app looks, and the owner approved each screenshot difference. A sync keeps our local edits: design tokens, sizes, colours, Portuguese strings and local behaviour. Where we had no local edit, it takes Vega's code. Three Vega defaults that move things on screen were not taken: Select still opens as a popper below its trigger, DropdownMenu content is not aligned to the start of its trigger, and Tooltip keeps the Radix delay and a 4px offset.

Two parts of upstream are adapted:

- **Imports.** Vega imports every primitive from the `radix-ui` package. The project keeps the separate `@radix-ui/react-*` packages, so each file imports its primitive as `import * as DialogPrimitive from '@radix-ui/react-dialog'`. Only that line differs from upstream, and no dependency is added.
- **State variants.** Vega's classes use `data-open:`, `data-closed:`, `data-checked:` and six more variants that shadcn ships in its own `tailwind.css`. The nine `@custom-variant` blocks are copied into `resources/css/app.css`, with the shadcn version they came from, instead of adding the `shadcn` package.

Consequences:

- No primitive uses `forwardRef`, and `eslint.config.js` sets `@eslint-react/no-forward-ref` to `error` (the preset only warns), so a sync that brought it back would fail lint.
- A focused field with an error has a solid red ring. Vega's invalid styles hide its focus ring, so each field primitive adds `aria-invalid:focus-visible:ring-destructive`. Keep it in a sync.
- A caller that overrides one of Vega's prefixed classes needs the same prefix. For example, `dialog-shell.tsx` sets `sm:max-w-xl` on `DialogContent`, and the mobile sidebar sets `data-[side=left]:w-[245px]` on `SheetContent`.
- `command.tsx` keeps its own `CommandInput`, because Vega's needs the `input-group` component, which the project does not have. Its `CommandItem` draws no check icon, because `searchable-select` draws its own.
- `badge`, `calendar`, `collapsible` and `skeleton` have not been synced yet. They use no `forwardRef`.
- [`docs/components-ui.md`](../components-ui.md) describes how to run a sync. Moving to another style means repeating the visual check and changing this record.
