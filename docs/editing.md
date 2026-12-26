# Changing the pages on the website

With a session of the [control panel](panel.md) open, every page of the website has a small bar at the bottom, which only the owner sees. **Edit page** shows the page with its blocks marked. **Done** goes back to the page as visitors see it.

## Blocks

- **Move:** drag a block by its name, or use its arrows. The horizontal arrow takes it to the other column. A page with an empty left column has only one, and so does the home page.
- **Add:** the button **Add** has the blocks that are not on the page. They can be pressed, and go under the header, or dragged to their place. Every page can have the blocks of the home page about the whole library.
- **Remove:** the cross. The block goes back to **Add**.
- **Items:** how many a list shows.
- **Back to original**, at the end of the page, gives the blocks that these pages had at first. The options of each kind of page are there too, such as the order of the songs.

The blocks belong to the kind of page: moving one on an artist moves it on every artist. On a list with several pages, they are changed on the first one.

## Texts

**Add > Add text** puts a text of the owner on that page only: that artist, that album, that genre. It has an optional title, and headings, lists, quotations and links. It is written in the language in which the website is being read, and only shown in the languages in which it is written. It is one more block, so it moves with the same buttons.

A removed text waits in **Add**, and comes back from there. A text stays on its page when the library changes the name or the address of the page.

Every change is saved at once and visitors see it immediately. Without JavaScript, everything works with the buttons and a Save button in each text.

## Code

- `src/Render/Layout.php` has the blocks of each kind of page and puts the texts among them. The setting is `blocks.<page>`. The settings before 0.11.0 (`home_layout`, `layouts.<page>.left`, `layouts.<page>.right` and `nowplaying.pages`) still count on the pages that have not been changed since.
- `templates/blocks/` has the HTML of the blocks.
- `src/Panel/PageEditor.php` and `templates/edit/` write the tools, and `src/Panel/Sections/Editing.php` gets their forms, at `admin/edit/`. They need the session and its token, like the ones of the panel.
- `src/Storage/OwnStore.php` keeps the texts in the tables `texts` and `text_versions`. An import does not touch them, and the [backups](publishing.md) have them.
- The pages that the owner sees are made each time and are never in the page cache. What a visitor receives has nothing of this: no HTML, no styles and no script.
