# What the visitors do

Visitors can write comments on any page, vote for the songs that they want the owner to listen to, recommend others, react to songs and albums, and compare their Last.fm account with the plays of the owner. They need no account, and everything works without JavaScript.

It needs a random value of 32 characters or more in `session_secret`, in `config.ini`, as [the panel](panel.md#the-first-visit) does. Until then there are no forms.

## Comments

The block **Comments** is at the end of every page, and can be [moved or removed](editing.md#blocks) like the others. A visitor writes a name and a text, and can answer another comment.

Nothing is on the website until the owner publishes it in **Comments**, in the control panel. There the owner also answers, which publishes the comment too, and says which words are not wanted. With the session of the panel open, what the owner writes on the page itself is published at once.

The published comments are found by the [search](search.md), and stay with their page when its address changes.

## Votes

`votes/` has the most voted songs, and a search to vote for any other. The page of each song has the button too. A vote ends when the song is played after it: the song then goes to the list of the ones listened to thanks to the visitors.

A connection has one vote a day for each song, and 20 votes a day in total. The people of one home, or of one office, can share a connection.

In **Votes**, in the panel, the owner can forget the votes of a song, and make a playlist of rules with the most voted ones, which the [agent](agent.md) creates in Music. Making it again replaces its songs.

## Recommendations

`recommend/` has the songs that visitors recommend, also when they are not in the library: title, artist and, if they want, why. Nothing is there until the owner accepts it in **Recommendations**, in the panel. When a song is in the library, or arrives later, it has a link to its page.

The same song is only saved once, also when it was removed. The words that are not wanted are the ones of the comments.

## Reactions

The page of each song and album has four reactions, with how many of each there are. A connection has one a day of each kind for each song or album, and 60 a day in total. They are turned off in **Votes**, in the panel.

## Comparison with Last.fm

`compare/` asks for the name of an account of Last.fm. It shows the artists in common, the affinity and what each one could discover. The page is only there with a key of Last.fm, which is free: [ask for one](https://www.last.fm/api/account/create) and write it in `api_key`, in the section `[lastfm]` of `config.ini`.

The affinity is the Bhattacharyya coefficient of the plays by artist: the sum, for each artist in common, of the square root of its part of the plays of one multiplied by its part of the plays of the other. It uses the 500 most played artists of the visitor and all of those of the owner.

A visitor can compare 10 times an hour, and all of them together 200 times.

## How spam is stopped

This is for the comments and the recommendations.

Nobody has to solve a puzzle. What looks like spam goes to the removed ones of the panel, where it can still be published:

- The page only has a button. The form is given to whoever asks for it, with a signed mark that is only right for that visitor and that form, from 3 seconds to one day after.
- A field that people do not see. Many robots fill it in.
- Two links or more, a link in the name or in the title, code of links, or one of the words that the owner does not want.
- A text that was spam before, or a visitor who has just sent some.

A visitor can send 6 comments and 6 recommendations an hour, and all of them together 300 of each a day that are not published. Links are shown as text, so nobody gains anything with them.

## What is kept

- **Of a comment:** the name, the text, the page and the date.
- **Of a recommendation:** the song, the artist, the reason and the date.
- **Of a vote or a reaction:** the song or the album, the kind and the date.
- **Of a comparison:** the most played artists that Last.fm answers, with a code instead of the name of the account. They are used again for 10 minutes, and deleted after an hour, by the next comparison or by the daily task of the [analytics](analytics.md).
- **Of the visitor:** a code worked out from the address of the connection, the day and `session_secret`. It is another one every day, nobody can work out the address from it without `session_secret`, and it is forgotten after 2 days.

What the owner removes is deleted after 30 days, or at once with the button of the panel. There are no cookies and no email addresses. Nothing is sent to other companies, except the name of the account that a visitor writes to compare it, which the server sends to Last.fm. That name is not in the address of the page, so it is not in the access log either.

## Code

- `src/Render/FormGuard.php` has the mark of the forms and the rules against spam, which `Comments.php` and `Recommendations.php` use. `Visitors.php` has the code of the visitor and the limits of the votes and the reactions.
- `src/Render/Lastfm.php` asks Last.fm, and `Comparison.php` compares.
- `src/Storage/CommentStore.php`, `RecommendationStore.php`, `VoteStore.php`, `ReactionStore.php` and `ComparisonStore.php` have a table each. The first two extend `ModeratedStore.php`, and `CommentSource.php` gives the comments to the search.
- `src/Panel/Sections/Comments.php`, `Votes.php` and `Recommendations.php` are the sections of the panel.
- `tests/visitors.php` and `tests/taking_part.php` have the tests.
