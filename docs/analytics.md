# Analytics

The section **Analytics** of the [control panel](panel.md) shows the visits. They come from the access log that the web server writes anyway: the pages have no tracking code and no cookie for this.

## Setting up

1. In `config.ini`, write the path of the database in `analytics`, and the path of the log in `access_log`. It has to be in the format called "combined", which is the usual one in Apache and nginx.
2. If the server moves the log to a file for each month, write it in `access_log_archive`, with `{month}` in the place of the month. If it leaves the lines in another file until then, write it in `access_log_rotated`: without it, visits are lost each time that the log is emptied. cPanel does both:

   ```
   access_log = "<home folder>/access-logs/example.com-ssl_log"
   access_log_archive = "<home folder>/logs/example.com-ssl_log-{month}.gz"
   access_log_rotated = "<home folder>/logs/example.com-ssl_log.bkup"
   ```

3. Add a cron job that runs every hour:

   ```
   17 * * * * php <project folder>/tools/analytics_update.php
   ```

It only writes something when there is a problem, so the server can send it by email. `--verbose` shows what was added.

The first time, it reads up to 60 days back, if the server still has them. Then it goes on from the last line that it read. If the log cannot be read, or the server is moving it at that moment, nothing changes and the next run reads everything that is pending.

## Who is counted

Most visits to a website are of bots, and many say that they are Chrome or Firefox. What they hardly ever do is to run the script of the page. That script asks for `nowplaying` on every page, to show the song that plays, and that request in the log is what shows that a visitor is a person.

- Until it arrives, the pages of a visitor wait apart. When the day is over, the ones that still wait are deleted.
- **People who are missing:** the ones who browse without JavaScript, or who block that request. The website works the same for them.
- **Bots that are left:** the few that use a complete browser and do not say what they are.
- **The owner does not count.** A browser where the panel has been opened with the account sends `nowplaying?own`, and its pages of that day are deleted. A phone or another computer counts until the panel is opened once on it. For old visits, `--own=ADDRESS` leaves out those from an address, which is not kept.

## What is counted

| Figure | What it is |
|---|---|
| Page views | Pages opened by people. The panel, the API, the images and the redirects do not count, and neither does putting a list in another order or playing something from its image |
| Visitors | Different visitors of each day, added up |
| Sessions | Pages of one visitor with less than 30 minutes between them |
| Pages not found | Addresses that do not exist and that a person asked for. Almost all of these requests are of programs that try addresses, and they do not count. The list is only there when it has something, and then it usually means a broken link |
| Languages | The one in which each visitor sees the website. It is known from the address of `site.js`, which the browser asks for once a day. When it is not in the log, it counts as the default one |
| Searches | The suggestions ask while the visitor types, so only the last search of each 15 seconds counts. Another page of the same results is not another search |

Bots are not counted. They can be [blocked](website.md#bots) in the same section.

## Visitors now

The first card shows who is on the website at this moment: the page that each visitor has open, where the visit came from and its country.

- It is read from the end of the access log each time that the section is opened, so it does not wait for the cron job. Nothing is written or kept. It needs `access_log`, and the web server has to let PHP read that file.
- The script of the website asks for `nowplaying` when a page opens, and once a minute while it is on the screen. A visitor is there until 5 minutes after the last of those requests.
- People without JavaScript are missing, as in the other figures, and the owner does not count.
- The source is the one of the first page of the visit, if it was in the last 2 hours.
- With JavaScript, the card is updated once a minute. **Update** does the same without it.

## Where visits come from

Each session has the source of its first page:

| Channel | What it is |
|---|---|
| Direct or unknown | The address was typed or saved, or the link was in an app or a website that does not say where it is |
| Organic | A link in the results of a search engine. The list of them is in `Reports.php` |
| Referral | A link in any other website, or in another page of the same domain |

The browser gives the source, and the website with the link decides how much of it. Many only give the domain, and then the page is not known. For the links that you write yourself, add `utm_source` to the address with the page where the link is, and the list shows that page:

```
https://example.com/music/?utm_source=soundcloud.com/your-name
```

A plain name, such as `utm_source=newsletter`, also works.

## Privacy

- No IP address is kept. A visitor is a hash of the address, the browser and a random value.
- That value changes every day and is deleted when the day is over. Nobody can be followed from one day to the next.
- The country is looked up on the server, in the free list [DB-IP Lite](https://db-ip.com), which is downloaded once a month beside the database.
- The source of a visit is kept without its query, which can have personal data.
- **Visitors now** uses the address only to group the requests and to look for the country. It is not shown, and nothing of it is kept.
- Visits are deleted after 6 months, 1 year or 2 years, as chosen in the panel.

## Code

`tools/analytics_update.php` is the cron job. In `src/Analytics/`, `AccessLog.php` reads the lines, `Collector.php` decides what each one is, `Source.php`, `UserAgent.php` and `Countries.php` say where it comes from, `Now.php` finds the visitors of this moment, and `Reports.php` makes the figures of the panel. `src/Storage/VisitStore.php` writes the database, which is described in `sql/analytics/`.
