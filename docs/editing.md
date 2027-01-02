# Changing the pages on the website

With a session of the [control panel](panel.md) open, every page of the website has a small bar at the bottom, which only the owner sees. **Edit page** shows the page with its blocks marked. **Done** goes back to the page as visitors see it.

## Blocks

- **Move:** drag a block by its name, or use its arrows. The double arrow takes it to the next column of its row.
- **Add:** the button **+ Add** at the end of each column has the blocks that are not on the page, in groups by what they are about, and puts the one that is pressed right there. The home page and your own pages can have every block that is not only of one page: albums, songs, the most and last played, the charts of each period, the years, the statistics, the loved ones, the discoveries, the radios, and the votes and recommendations of the visitors. The other pages only offer the blocks that make sense on them: **Radios** has the map, the stations, the ones of each genre and **Now playing**. A block that was already on a page stays until it is removed. On an artist, an album, a genre, a country, a language, a year, a decade, a playlist or a folder they are only about its songs: **Top genres** in a playlist has the genres of that playlist. On the page of a song they are about its artist. **Now playing** and **Radios** are the same everywhere.
- **Remove:** the cross. The block goes back to **+ Add**.
- **Items:** how many a list shows. **Albums**, **Songs** and **Artists** follow the general number, in **Site settings**, until theirs is changed. The rest are in the other pages of the list.
- **Double width:** in a wide column, a block takes all of it or shares it with the next one: the buttons **½** and **1**.
- **Options**, on the blocks that have them: whether albums and artists are a grid with their images or a list, whether **Recently played** is a table or a list, the columns that a table shows, the order in which the albums, songs, artists, genres, countries or languages start, the lists of a chart, the tabs of the periods in **Top songs**, how the related songs are chosen, or for how long **Now playing** keeps the last song.

The blocks belong to the kind of page: moving one on an artist moves it on every artist. On a list with several pages, they are changed on the first one.

## Rows

A page is made of rows. The buttons of each one say its columns: one of full width, two equal ones, a narrow one on the left or on the right of a wide one, or three. Any block fits in any column: its look depends on the width that it has.

- **+**, between two rows, adds one there. A block can also be dropped on it, and it gets a row of its own.
- **⊞**, in rows of equal columns, shares out the blocks so that the columns end at almost the same height. What is left is filled by the last block of each column, so there are no holes. This button needs JavaScript, because it measures the blocks.
- A row can be moved up and down, or removed with its blocks. One that loses its last block goes away, and visitors do not see the empty ones.
- On a phone there is only one column.

## Texts

**+ Add > Add text** puts a text of the owner on that page only: that artist, that album, that genre. It has an optional title, and headings, lists, quotations and links. It is written in the language in which the website is being read, and only shown in the languages in which it is written. It is one more block, so it moves with the same buttons.

A text that is pasted, from another page or program, keeps the format that the editor has: bold, italics, links, headings, lists and quotations. Colours, fonts, images and tables are left out, and the links to this website lose its domain. The server checks it again when it is saved, in `src/Panel/HtmlCleaner.php`. To paste only the words, paste without format, with the keys of the browser. The texts of the control panel have the same editor.

A removed text waits in **+ Add**, and comes back from there. A text stays on its page when the library changes the name or the address of the page.

Every change is saved at once and visitors see it immediately. Without JavaScript, everything works with the buttons and a Save button in each text.

## Data of the songs

On a song, an album or an artist, the first card has the fields of its songs: title, artist, genre, language, country, loved and the others. They change on the website at once, and the Mac writes them in the files and in Music: [how it works](corrections.md#on-the-pages-of-the-website).

## Images

While a page is being changed, the picture of an artist, an album, a song, a playlist or a radio station has a button to choose another one. The new picture takes the place of the old one everywhere on the website, and the file of the old one is deleted from the server. **Remove this image** asks the [agent](agent.md) for the one of the library, which comes back in its next synchronisation.

- JPEG, PNG, WebP and GIF. The browser makes the large ones smaller before it sends them.
- The picture of a song is that of its album.
- The image in the files of music is not touched, and a synchronisation does not bring the old picture back.
- The page of credits leaves out the photos that have been replaced.

## Backgrounds

**Background**, in the bar, puts an image behind the page, which fades out downwards, and another one behind the heading, which becomes taller and has white letters. They are only for that page. Their author, license and source appear on the page of credits, with a link to the page.

## Pages

**Pages**, in the control panel, creates a page of the owner, such as "About". It opens on the website, ready to write its title and its content with the same editor. Until **Published** is checked, only the owner sees it, and search engines and visitors get a page that does not exist.

- Each language has its title and its content. A language in which the page is not written shows the one of the default language.
- The address can be changed, and the earlier one leads to the new one. An address that the website already uses is refused.
- It can also have texts and the blocks of the home page. Its blocks are shared by all these pages.
- The published ones are in the site map and in the [search](search.md).
- A deleted page can be recovered in **Pages**.

A page is not in any menu until it has a link: **Menus**, in the [panel](panel.md#menus), has all of them in its lists.

## Code

- `src/Render/Layout.php` has the blocks of each kind of page and puts the texts among them. The setting is `blocks.<page>`, with a list of `rows`. `without`, in a block, has the columns that its table does not show, `order` how it starts, such as `plays-desc`, and `view` how it shows its items: `grid`, `list` or `table`. `SHARED` has the blocks of one page that the others can have too, `FITTING` the ones that **+ Add** offers on each kind of page, and `THEMES` its groups. What is not saved is the usual thing. The names of the blocks that changed in 0.38.0 are still read. The columns `left` and `right` that it had until 0.16.0 are still read. The settings before 0.11.0 (`home_layout`, `layouts.<page>.left`, `layouts.<page>.right` and `nowplaying.pages`) still count on the pages that have not been changed since.
- `templates/blocks/` has the HTML of the blocks. `$page['scope']`, from `Pages.php`, says which songs a page is about.
- `public/assets/css/website/media.css` has the look of the blocks by their width, with container queries. [How the styles are written](styles.md).
- `src/Panel/LayoutEditor.php` changes the rows.
- `src/Panel/PageEditor.php` and `templates/edit/` write the tools, and `src/Panel/Sections/Editing.php` gets their forms, at `admin/edit/`. They need the session and its token, like the ones of the panel.
- `src/Storage/OwnStore.php` keeps the texts in the tables `texts` and `text_versions`. An import does not touch them, and the [backups](publishing.md) have them.
- The images are in the table `own_images`, by page, and their files in `own/`, in the folder of images: `<file>.jpg`, `<file>-300.jpg` and `<file>-full.jpg`. `src/Render/Images.php` puts them before those of the library.
- The backgrounds are in the table `backgrounds`, and their files in `own/` too: `back-<file>.jpg`, up to 2000 pixels wide, and `small-back-<file>.jpg` for phones.
- The pages are in `own_pages` and `own_page_versions`, and their earlier addresses in `own_page_moves`. They are of the kind `own` in `Layout`.
- The images and the pages are in the backups too.
- The pages that the owner sees are made each time and are never in the page cache. What a visitor receives has nothing of this: no HTML, no styles and no script.
