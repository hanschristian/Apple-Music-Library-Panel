# What the visitors do

Visitors can write comments, vote for the songs that they want the owner to listen to, recommend others, and react to songs and albums. They need no account, and everything works without JavaScript.

It needs a random value of 32 characters or more in `session_secret`, in `config.ini`, as [the panel](panel.md#the-first-visit) does. Until then there are no forms.

## Comments

The block **Comments** is at the end of the pages of artists, albums, songs, genres and playlists, and of the [pages of the owner](editing.md#pages). It can be [moved or removed](editing.md#blocks) like the others. No other page can have it.

A visitor writes a name, an email address, a text and, if they want, their website, and can answer another comment. The email is never on the website: only the owner sees it, in the panel. No message is sent to it, and nobody checks that it exists. The name of a published comment is a link to the website, which search engines are asked not to follow.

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

## How spam is stopped

This is for the comments and the recommendations.

Nobody has to solve a puzzle. What looks like spam goes to the removed ones of the panel, where it can still be published:

- The page only has a button. The form is given to whoever asks for it, with a signed mark that is only right for that visitor and that form, from 3 seconds to one day after.
- A field that people do not see. Many robots fill it in.
- Two links or more, a link in the name or in the title, code of links, or one of the words that the owner does not want, also in the email or the website.
- A text that was spam before, or a visitor who has just sent some.

A visitor can send 6 comments and 6 recommendations an hour, and all of them together 300 of each a day that are not published. Links in the text are shown as text, so nobody gains anything with them.

## What is kept

- **Of a comment:** the name, the email, the website, the text, the page and the date. The [backups](publishing.md) have them too.
- **Of a recommendation:** the song, the artist, the reason and the date.
- **Of a vote or a reaction:** the song or the album, the kind and the date.
- **Of the visitor:** a code worked out from the address of the connection, the day and `session_secret`. It is another one every day, nobody can work out the address from it without `session_secret`, and it is forgotten after 2 days.

What the owner removes is deleted after 30 days, or at once with the button of the panel. The email and the website go with the comment. There are no cookies, and nothing is sent to other companies.

## Code

- `src/Render/FormGuard.php` has the mark of the forms and the rules against spam, which `Comments.php` and `Recommendations.php` use. `Visitors.php` has the code of the visitor and the limits of the votes and the reactions.
- `src/Storage/CommentStore.php`, `RecommendationStore.php`, `VoteStore.php` and `ReactionStore.php` have a table each. The first two extend `ModeratedStore.php`, and `CommentSource.php` gives the comments to the search.
- `src/Panel/Sections/Comments.php`, `Votes.php` and `Recommendations.php` are the sections of the panel.
- `tests/visitors.php` and `tests/taking_part.php` have the tests.
