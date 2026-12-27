# The control panel

It is at `admin/`, inside the address of the website: `http://localhost:8000/music/admin/` in development. It has the language and the theme that the visitor chooses in the footer.

## The first visit

The [installer](install.md) creates the account. Without it:

1. In `config.ini`, write a random value of 32 characters or more in `session_secret`. Until then the panel is closed, and it shows a new value that can be copied.
2. Open the panel and choose the email and the password. There is only one account. On a server, the panel also asks for `session_secret`, so that nobody else can create it first.

The email is only the name to enter with: no message is sent to it.

## Entry

- **Passkeys:** they enter with the fingerprint, the face or the code of the device. A passkey only works at the address where it was made, so the development environment and the server need one each.
- **Second step:** a code of an authenticator app after the password. When it is turned on, the panel shows eight recovery codes, only once.
- **Too many attempts:** after 8 failed ones in 15 minutes, the visitor has to wait.
- **Forgotten password:** `php tools/panel_reset.php` deletes the account and nothing else. The next visit creates a new one.

If `session_secret` changes, every session ends and the second step has to be reset with the same command.

## Sections

| Section | What it is for |
|---|---|
| Dashboard | Figures of the library and lists of what needs attention |
| Correct songs | Tags of one or many songs, [written also in Music](corrections.md), and playlists in Music |
| Pages | New [pages of the owner](editing.md#pages), such as "About", and the deleted ones |
| Playlists | Playlists made of rules, which are only on the website, and the names, folders, descriptions and images of the ones of Music, [which are changed there too](corrections.md#playlists-folders-and-stations) |
| Radios | Order, data and logo of the radio stations, and new ones |
| Names and countries | Spellings that become one name, joint credits and countries of the artists |
| Discogs | Which Discogs record each album is, when there are several candidates or none |
| Site settings | Title, tagline, time zone, icon, languages and texts, with their translations |
| Theme | Colours, gradients, lights, glass, [fonts](#fonts), sizes and lists |
| Mac agent | State of the [agent](agent.md), its download, its token and its jobs |
| Listeners | Who can [listen to the songs of the Mac](listening.md), and how many at the same time |
| Comments | What the visitors write: [which comments are published](visitors.md#comments), answers and words that are not wanted |
| Votes | Songs that the [visitors vote for](visitors.md#votes), and their playlist in Music. The [reactions](visitors.md#reactions) are turned off here too |
| Recommendations | Songs that the [visitors recommend](visitors.md#recommendations), and which ones are on the website |
| Agent guide | How to install, use and remove the agent, and what it sends |
| Analytics | Visits, [read from the access log](analytics.md) of the server, and the bots that are blocked |
| Account | Email, password, passkeys, second step and open sessions |

Each field is saved when it is changed, and stations can be dragged. Without JavaScript there is a Save button in each form, and arrows to move things. The only exception are the passkeys, which browsers only offer to JavaScript.

A change is seen on the website at once: saving clears the page cache.

The blocks, the texts and the images of each page, and the footer, are changed [on the page itself](editing.md).

## Fonts

In **Theme**, the text, the titles and the menus can each have a font:

- **Of the device:** nothing is downloaded. A visitor who does not have it sees a similar one.
- **Of Google Fonts:** its name is written once and the server copies its files to `own/`, in the folder of images. The website serves them, so the browsers of the visitors never ask Google for anything. The [backups](publishing.md) have them.

Only the fonts in use are in the styles, and a browser only downloads the scripts that a page has. Japanese, Chinese and Korean letters always have the font of the device, because those fonts have more than a hundred files.

## The panel and the import

What is changed in the panel goes before what the agent or an import brings, and stays after each one. An emptied field, or the button "Back to original", gives the value of the import or the default one again. `php tools/db_import.php --replace` forgets what was changed in the panel and takes everything from the package.

## Code

`src/Panel/Panel.php` answers every request. Each section is a class of `src/Panel/Sections/` with a template in `templates/panel/`. `Fields.php` has every setting with its type and limits, and `Form.php` writes the fields. `Access.php` decides who enters.

Every form has the token of its session, and the browser has to say that it comes from the same website. Passwords are kept as a hash, sessions and recovery codes as a keyed hash, and the key of the second step encrypted.
