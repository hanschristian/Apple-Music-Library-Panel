# Definition of Done

An issue is closed when every point that applies to it is met.

## Behaviour

- [ ] Tested in the development environment.
- [ ] Works without JavaScript. Any exception is explained in the issue.
- [ ] The person responsible for the project has reviewed every visible change in development.
- [ ] Nothing is published in production before it is approved in development.

## Texts

- [ ] No visible text is written in the code. Every string is a translation variable.
- [ ] Every string is translated into all the interface languages: `en`, `es`, `fr`, `de`, `pt-PT`, `it` and `ja`.

## HTML, CSS and accessibility

- [ ] HTML and CSS are valid under the W3C standards.
- [ ] HTML is semantic, with no unnecessary elements or classes.
- [ ] Acronyms use `<abbr title="">`.
- [ ] Every link and action button has a `title` that describes its content or function.
- [ ] Text and controls meet WCAG 2.2 level AA in the light and dark themes.
- [ ] Every field has a visible label, or the heading of its column in a table, and its error is beside it.
- [ ] It can be read and used without styles, without JavaScript, only with the keyboard, at 320 px and with the text at 200%.

## Privacy and security

- [ ] There is no personal data in code, tests, documentation, issues or commits: no credentials, host names, IP addresses, email addresses, user paths or library data.
- [ ] Every new folder outside `public/` denies web access with its own `.htaccess`.
- [ ] The secret scan passes.

## Release

- [ ] `CHANGELOG.md` has a new numbered version.
- [ ] The person responsible for the project has approved it. Until then, the issue stays open.
