# How the styles are written

The sources of the <abbr title="Cascading Style Sheets">CSS</abbr> are in `public/assets/css/`. They are made to be read and changed by hand, in [Espresso](https://www.espressoapp.com/) or in any other editor. `docs/site.css`, of the website of the project, is written in the same way.

## Files

Each file has one concept. `src/Render/Assets.php` has the list of the files of each part, in the order of the cascade, and the server joins them: a page asks for one file only. A new file has to be added to that list.

| Folder | Files | Where they are used |
|---|---|---|
| `website/` | `variables`, `base` (elements, tables and texts), `decoration` (glass and animations), `layout` (rows, header and footer), `controls` (buttons, fields, tabs and search), `modules`, `backgrounds` (images of the owner) and `media` (media and container queries) | The website and the control panel |
| `forms/` | `forms` and `media` | The forms of the control panel, and those of the owner on the website |
| `editor/` | `editor` and `media` | The tools of the owner on the pages of the website |
| `panel/` | `base`, `layout`, `modules`, `analytics` and `media` | The control panel |

The colours, the gradients and the fonts that the owner chooses are not in these files: `src/Render/Theme.php` writes them as variables, before the rest.

## Style

```
/* @group Pager */

.pager a[aria-current], .pager a:hover {
	color: var(--accent-ink);
	font-weight: 600;
	}

/* @end */
```

- One property per line, indented with a tab. The closing brace has the indentation of the properties.
- A space after the colon and before the opening brace. A comma and a space between selectors, and between the values of a function.
- The rules of a group go in alphabetical order, and so do the selectors of a rule and its properties. Signs such as `.`, `#` and `:` do not count.
- Variables go before the other properties. The prefix of a browser does not count for the order: `-webkit-mask` goes just before `mask`.
- Each group is between `/* @group Name */` and `/* @end */`, which Espresso shows as a folder.
- The steps of an animation have one line each.
- The rules are the ones of the smallest screen. `media` adds what changes from each width, in `em`.
- Texts and spaces are in `rem`, and only borders and shadows in `px`. Nothing sets the size of the text of the page in pixels.
- The colours are variables of `variables`, or are mixed from them. A rule has no colour of its own.
- No `!important`, except for `[hidden]` and for what each person asks of the browser, such as less motion.
- The media and container queries go in the file `media`. Only the ones that are inside a `@supports` stay with their rules.

## When the order changes the result

Between two rules with the same specificity, the last one counts. When the alphabetical order would change what is seen, the result goes first, and the rule that has to win is written after the other one. For example, `.edit.after` goes after `.edit.before`. The groups, the files and the widths of `media` are in the order of the cascade for the same reason.

`tests/styles.php` checks the groups, the tabs, and the order of the properties and of the selectors of each rule.
