# Comments and votes of the visitors

Visitors can write comments on any page and vote for the songs that they want the owner to listen to. They need no account, and everything works without JavaScript.

It needs a random value of 32 characters or more in `session_secret`, in `config.ini`, as [the panel](panel.md#the-first-visit) does. Until then there are no forms.

## Comments

The block **Comments** is at the end of every page, and can be [moved or removed](editing.md#blocks) like the others. A visitor writes a name and a text, and can answer another comment.

Nothing is on the website until the owner publishes it in **Comments**, in the control panel. There the owner also answers, which publishes the comment too, and says which words are not wanted. With the session of the panel open, what the owner writes on the page itself is published at once.

The published comments are found by the [search](search.md), and stay with their page when its address changes.

## Votes

`votes/` has the most voted songs, and a search to vote for any other. The page of each song has the button too. A vote ends when the song is played after it: the song then goes to the list of the ones listened to thanks to the visitors.

A connection has one vote a day for each song, and 20 votes a day in total. The people of one home, or of one office, can share a connection.

In **Votes**, in the panel, the owner can forget the votes of a song, and make a playlist of rules with the most voted ones, which the [agent](agent.md) creates in Music. Making it again replaces its songs.

## How spam is stopped

Nobody has to solve a puzzle. What looks like spam goes to the removed comments of the panel, where it can still be published:

- The page only has a button. The form is given to whoever asks for it, with a signed mark that is only right for that visitor and that page, from 3 seconds to one day after.
- A field that people do not see. Many robots fill it in.
- Two links or more, a link in the name, code of links, or one of the words that the owner does not want.
- A text that was spam before, or a visitor who has just sent some.

A visitor can send 6 comments an hour, and all of them together 300 a day that are not published. Links are shown as text, so nobody gains anything with them.

## What is kept

- **Of a comment:** the name, the text, the page and the date.
- **Of a vote:** the song and the date.
- **Of the visitor:** a code worked out from the address of the connection, the day and `session_secret`. It is another one every day, nobody can work out the address from it without `session_secret`, and it is forgotten after 2 days.

What the owner removes is deleted after 30 days, or at once with the button of the panel. There are no cookies, no email addresses, and nothing is sent to other companies.

## Code

- `src/Render/Comments.php` has the mark of the form and the rules against spam. `src/Render/Visitors.php` has the code of the visitor and the limits of the votes.
- `src/Storage/CommentStore.php` and `VoteStore.php` have the tables `comments` and `votes`, and `CommentSource.php` gives the comments to the search.
- `src/Panel/Sections/Comments.php` and `Votes.php` are the sections of the panel.
- `tests/visitors.php` has the tests.
