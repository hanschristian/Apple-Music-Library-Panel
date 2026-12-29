# Design decisions

Why Apple Music Library Panel is made as it is.

## One SQLite file instead of a database server

A personal library has one writer and many readers. SQLite is enough, comes inside PHP and makes a copy of the whole website a matter of copying a folder. Only `src/Storage/` knows the database engine.

## Pages kept on disk

A page is written to disk on its first visit, in each language and theme, and all of them are deleted when the data changes. With a library of 8,700 songs, a page took about 45 ms to make and 2 ms to serve from disk in tests.

## It works without JavaScript

The website is <abbr title="HyperText Markup Language">HTML</abbr> with forms and links. JavaScript only adds comfort, such as suggestions in the search, dragging blocks or saving each field as it is edited. In the panel, only the passkeys need it, because browsers offer them in no other way. On the website, only the player of YouTube does.

## One address in every language

The path of a page is the same in every language, so a link works for everyone, and a cookie remembers the choice of the visitor. `?hl=` after the address asks for one language, for the links that need it and for the search engines.

## The Mac sends, the server never asks

The library is on a Mac at home, behind a router. The agent compares a hash of each record with the ones that the website has, and sends only the differences. Everything is applied in one transaction: if something is wrong, nothing changes.

## An ID for each song

The ID that Music gives to a song does not survive if the file is added again. [An ID in the tags of the file](song-ids.md) does, so the address and the history of a song stay with it.

## Analytics from the access log

The server already writes down each visit, so the pages need no tracking code. [No <abbr title="Internet Protocol">IP</abbr> address is kept](analytics.md).

## Accessibility

Text and controls aim for level AA of the <abbr title="Web Content Accessibility Guidelines">WCAG</abbr> 2.2 in both themes. The [Definition of Done](definition-of-done.md) has the full list that each change has to meet.
