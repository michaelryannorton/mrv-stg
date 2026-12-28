---
title: For administrators
audience: administrator
---
## Accounts and roles {#help-admin-accounts}

Under **Users**, invite a person with **Invite user**; the link is valid for 7 days and you never see their password. Under **Roles**, tick **Editor**, **Curator**, **Artist**, **Market manager** and **Organization manager** in any combination; a person can hold several at once and uses everything each one allows. No role is ticked when the form opens; tick none for a community member, a person who uses the community groups only and is in no group. An artist account is tied to an artist page, so add the artist under **Art** first, then pick it when **Artist** is ticked. When **Market manager** is ticked, tick at least one market they look after; the invitation will not send without one; the same applies to **Organization manager** and the organizations. Only organizations that already exist are offered. The invitation email names every role. On a person's page, **Save roles** changes them: unticking one leaves the others, ticking a role on a community member replaces that status, and unticking the last role makes the person a community member again. Administrators are not managed here. You can also resend or revoke an invitation, assign channels (shown for anyone who is an editor or a curator), add or end markets (**Markets**, shown for a market manager) or organizations (**Organizations**, shown for an organization manager; **End** keeps the history and only stops their access), suspend an account and remove it. Unticking **Market manager** or **Organization manager** ends all of the person's markets or organizations. Suspending, removing and revoking are under **Restrict or remove**, at the foot of the person’s page.

| Role | Can use |
|---|---|
| Editor (all collections) | [Pages and pictures](#help-editor-pages), the [menu](#help-editor-menu), [footer](#help-editor-footer) and [site settings](#help-editor-settings), [art](#help-editor-art), [farmers markets](#help-editor-markets), [museums](#help-editor-museums), [outdoor places](#help-editor-outdoors), [art galleries](#help-editor-galleries), [Find Help listings](#help-editor-find-help), the [Lead a Group guides](#help-editor-lead-a-group), [curating](#help-curator-channels) assigned channels and a [public profile](#help-curator-profile) |
| Collection editor | The [collections](#help-editor-review) ticked on their screen under **Collection access**, and no other part of the site's content. They cannot make a record Public or download data |
| Curator | [Curating](#help-curator-channels) assigned channels and a [public profile](#help-curator-profile) |
| Artist | [Their own artist page](#help-artist-page) |
| Market manager | [The page of each market assigned to them](#help-market-manager), and no other market |
| Organization manager | [The events and profile of each organization assigned to them](#help-organization-manager), and no other organization |
| Community member (no role ticked) | The [community groups](#help-groups-directory) only |

A person with several roles can use all of what their roles allow. They land on **Curate** when they sign in only if they are an editor, a curator or both; with any other role they land on the **Dashboard**.

Under **Collection access** on the same screen, tick the collections a person may work on: Outdoors, Art Galleries, Find Help, Lead a Group guides, Museums, Farmers Markets, Public Art. One tick is enough for a person who curates only that collection and has no interest in the others; the same ticks are offered on **Invite user**, and the invitation email names them. A person with a tick can open that collection's list and records, read its private notes, and mark records Complete. An administrator reviews each one. The Editor role reaches every collection without ticks. Unticking the last collection takes the access away; each tick and untick is recorded in the moderation log.

Under **Group powers** on the same screen, tick **May change who can see a group and who can join it** to let that person change a group's visibility (Hidden, Listed or Public) and whether people join by invitation or on their own, in the groups they lead. Without it a group's leaders see these settings but cannot change them; you can always change it yourself. Save the panel with **Save group powers**; it does not change the roles. Each time you give or take back a power it is written to the moderation record with your name and the date.

A second box under **Group powers**, **May add or change a waiver on an event**, lets a leader write a waiver. Without it the event form has no waiver box, and a waiver already on an event stays in force.

A third box, **The people who run this person's groups are asked who came, after each event**, is given to a group's owner. The question is asked for that group's events only while the owner has it. See **Attendance** under Groups and reports.

## Reviewing and publishing collections {#help-admin-review}

The seven collections (Outdoors, Art galleries, Find Help, Lead a Group, Museums, Farmers Markets, Public Art) reach the public pages only when an administrator makes a record **Public**. When the review workflow was added to Museums, Farmers Markets and Public Art, every record that was on the page stayed on it as Public. For Public Art the artworks are the records that go through review; artists, shows and what artists send keep their own approval, and **Withhold** stays a separate setting that only you change. An import adds records as **In progress**, with the research file's own answer about showing them kept for your review. An editor marks a record **Complete** when it is ready, which only puts it in your queue.

- **Your queue.** On a list, choose **Needs attention** > **Complete, awaiting review**. Open a record, read the note from the editor (in its history) and the private notes, then choose **Make Public**, or **Return to the editor** with a note saying what to change. A returned record shows in the editor's **Returned** filter.
- **Many at once.** Tick rows, or **Select all N that match the filters**, and choose **Make Public**, **Return to the editor**, **Hide from the page** or **Assign to…**. One action changes at most 1,000 records. A record that is on hold, or a provider on hold or closed, cannot be made Public and is skipped with the reason.
- **Hide from the page** takes a Public record off the page and keeps it. An edit to a Public record keeps it Public and shows it under **Changed since made Public**; that includes an edit by a market's manager.
- **Assign to…** gives a record to a named person who has access to its collection. An editor can take an unassigned record; only you can reassign one.
- **Private notes** on every record say who can read them: you and the editors of that collection.
- **History** on each record lists who changed what and when, including your own state changes and bulk actions.

## Picture rights {#help-admin-picture-rights}

**Picture rights** in the sidebar lists every picture of Museums, Public Art, Outdoors, Art Galleries or Farmers Markets with its rights record. A picture is shown to visitors only when it is ticked for the page and its rights are **Cleared**. Choose the collection, then narrow the list by status, basis, license restrictions (non-commercial, share-alike, no derivatives) or **Needs a look**: pictures cleared at import with nobody having looked, pictures ticked for the page but not cleared, permissions that have ended, permissions ending within 60 days, and pictures with no record that they were not made with AI tools (the ones in place before the box existed). The line at the top counts the Public records that have no shown picture; they are returned to an editor when an administrator runs the clean-up, and listed under **No approved picture** on the collection's list.

- **Confirm as checked** records that you looked at a picture cleared at import against its source, and that it is a photograph made without AI tools; the site keeps that statement with your name. **Take the clearing back** sets pictures to **Not checked**, which takes them off the pages. Each is written to the history of the museum or artwork.
- Change a picture's status, basis or evidence on the record it belongs to. An editor can clear public-domain, CC0 and open-license pictures; you clear any other basis, and any photograph of a work of art in a gallery. A picture with a license on the known open list, a creator and a source address is cleared and ticked without a person, and is marked as cleared at import. A photo a market manager sends starts **Not checked** with the manager's confirmation kept beside it, and only you clear it.
- **Download this list (CSV)** asks for your password again and is written to the download log.

## Downloads {#help-admin-export}

Only administrators can download a collection's records. On a collection's list, **Download this list** gives the records the filters show (CSV or JSON), and **Download everything** gives the whole collection. Each download asks for your password again, includes the private notes, is limited to ten an hour per person, and is recorded with who, which collection, how many records and when. Editors and people given a collection have no download. Public pages can still be read by anyone page by page.

## Groups and reports {#help-admin-groups}

**Groups** is switched on or off by a server setting (`GROUPS_ENABLED`). While it is off, its pages and its help are open to administrators only.

- **Groups** lists your own groups, and below them every other group.
- **Manage groups** creates and edits a group, and **Administer**, under **Manage** on a group's page, opens the same screen: name, description, welcome message, rules, city, topics, links, cover picture and status, and who can see it and who can join it. **Who can join** is *Only people invited*, *Anyone with an account* (possible only for a Public group) or *People who ask and are approved* (possible for a Public or Listed group). With the last one the form also shows up to three **questions for people who ask to join**; a group made here starts as *Anyone with an account*, and groups that already exist stay *Only people invited* until you change them. A draft group can be opened by its leaders and administrators only.
- **Join requests**, a button on **Manage groups**, shows how people ask to join groups that take requests, for the last 30 days, 90 days or all time. **Decision speed** gives the requests waiting now, the age of the oldest and its group, the median and mean time from request to decision, the share approved and declined, requests taken back and requests received each week, with a chart of waiting requests by age and a table by group. **Asking again** counts a person's second or later request to the same group, and those made after an earlier one was declined, by week, by group and by account (name, group, requests in all, repeats). It is how to notice a person who keeps asking a group that has declined them, or a queue the leaders are not reading; nothing stops anyone from asking, and what to do is for an administrator to decide. Every chart has a table with the same numbers. None of these figures show answers. **Newest requests** opens one request: what happened to it and when, and the other requests by the same person to the same group. The answers, note and message of a request, which the group's leaders no longer see once it is declined, taken back or the person has left, are on a separate screen, **Read the answers**. Opening it is written to the group's moderation record with your name.
- **Removed photos**, under **People and safety**, lists photos that were taken down and whose pictures are still kept: a photo a moderator removed, or one its author removed while a report was open. Nothing deletes them on its own. Each shows the picture, the group, who added it, when and by whom it was removed, and whether a report or an appeal on it is still open. Tick the ones to delete, filter by group or by how long ago they were removed, and press **Delete the pictures**. After the confirmation the picture files and the caption are gone; the record of the removal, any report and the log of decisions stay. A photo with a report or appeal still open is deleted only if you confirm that too, because the people deciding may still need to see it. A person can no longer appeal the removal of a photo whose picture was deleted.
- **Attendance**, under **People and safety**, shows what the people who ran events noted about who came. It exists for a group only while its owner holds the box described under the Users screen. Once an event is over, and for fourteen days, those who run it (those who may manage the event: the owner and co-organizers, who may schedule events, and the event's hosts) see **Note who came** on the event page and in their list of things waiting: the people who said Going with a tick for each, a button that ticks everyone, and a number for others who came and were not on the list. Ticks start from the check-in page where it was used. The first person to send it settles it for everyone; after that the question is gone and nothing in it can be changed by them. Only administrators read the answers: no leader, host or member is shown a mark, a count or this screen, and the check-in page's own **Who came** list is a separate record that is left as it was. This screen gives counts for a range of dates by group, by month and by event (the share is of those who said Going), an event's page with the names marked, a download of counts by event, and a download of who was marked. Both downloads open safely in a spreadsheet. **Delete** next to an event or a group removes the counts and names marked for it, after a confirmation, and cannot be undone; the deletion is written to the log of decisions without the group's name filed under the group. People who delete their accounts stay in the counts without a name.
- On a group's edit screen, **Members and leaders** gives a role to a person who already has an account, or removes them. A group has one owner; appointing another makes the first a co-organizer. 
- **Invite people**, under **Manage** on a group's page, makes a code or link to pass on, or sends an emailed invitation. A code is shown once. A group's owner and co-organizers can invite members; only an administrator can invite someone as a leader. Withdraw stops an invitation that has not been used up.
- **Members**, under **Manage** on a group's page, lists who belongs, with **Remove** and **Ban** in each row's menu. The owner gives the roles of co-organizer and moderator, and offers ownership to a member, who must accept. The owner and co-organizers remove or ban; a moderator can too where **Moderators can remove and ban members** is ticked. Removing lets a new invitation bring the person back; a ban does not until it is lifted.
- **Edit page** lets a group's owner and co-organizers change what the page says, its picture and its settings. The name, address and status are changed by an administrator.
- A member can **Report** a group, an event, a message or another member, **Block** a person (neither then sees the other in member lists) and leave. An owner hands the group on before leaving.
- A report sent from a public page without an account shows **A visitor**, with an email address if one was given. No more than ten an hour from visitors are emailed to you one by one; all are in the queue and the daily list.
- **Appeals** from members about a decision in a group are read at **Groups**: the line **Appeals waiting**, with a number, at the top of the page opens them. You can settle any appeal except your own, and one about a decision you made while another administrator or a leader can settle it. Only an administrator can settle one about what the owner or an administrator decided, or about an answer to a report kept from the group's leaders. Choose **Undo the decision** or **Keep the decision**; a note you type is shown to the person. You are emailed when one arrives.
- **Reports** in the side menu is the queue of all reports. Each shows who sent it and what was reported as it was then. You can set its status and add a note. **Act on this report**, at the foot, lists what can be done about it, such as suspending the account, removing or banning the person, archiving the group or removing what was reported. Each asks you to confirm, marks the report as acted on and keeps your note. For an event you can also open it. A report about a leader, about the group's page, or about a threat or a child goes to administrators only; the last two and reports about leaders are marked urgent. A group's leaders and moderators see other reports about their members, without the name of who sent them.
- Administrators get an email for each new report, and one a day listing those still waiting. A report about a person who has a profile picture or description also lets you remove both.
- A person can ask under **Settings** for their account to be deleted. You get an email, and **Users** marks the account. Open it and remove it there. A group the person owned then has no owner until you appoint one under **Manage groups**.

## If something serious is reported {#help-admin-incidents}

This is a draft of the steps for a threat, an assault, a child at risk, or anything like them. Change it to match what you will really do.

1. **If someone is in danger now, call 911.** For a child being exploited, also report to the CyberTipline of the National Center for Missing & Exploited Children, at report.cybertip.org or 1-800-843-5678.
2. Open the report under **Reports** (urgent ones are at the top) and set it to **Under review**.
3. **Keep what was reported.** The report holds a copy. Do not remove the account yet: removing it deletes that person’s replies and photos, except a photo a report is holding. Never download, copy or forward an image of child abuse.
4. **Stop it going on.** To stop the person using the site at all, **suspend their account**, from the report or under **Users**. To act in one group, remove or ban them, from the report. A leader or you can also **Pause new members**, **Pause posting** and **Pause announcements** under **Moderation**, set **Who outside the group can see it** to **Hidden** (a leader can change this setting only if you have allowed them), or archive it.
5. **Ask before acting further** where police or a lawyer are involved: what to keep, what to take down, and what you must report.
6. Tell the person who reported it that you have it, if they asked to be contacted. Do not promise secrecy you cannot keep.
7. Write what happened and what you did, with times, in the report’s notes.

**Suspending** signs the person out and keeps them out until you lift it. Their calendar feed and group email stop, email of messages they wrote that had not gone is dropped, their invitation links and codes stop working, and they are not named on public pages. Nothing of theirs is deleted: their memberships, event answers, posts and photos stay, so remove the ones that should not stay. A report's note becomes the reason kept with the account. An administrator account cannot be suspended.

## Sign-in {#help-admin-sign-in}

Administrators, editors and curators, and anyone who owns, co-organizes or moderates a group, enter a code sent by email after their password. If the site cannot send email, nobody who needs a code can sign in: set `SECOND_STEP=false` in the server’s settings file, run `php artisan optimize:clear`, and set it back once mail works.

## Reviewing events {#help-admin-queue}

**Review queue** has Pending, Past, Published and Rejected. Dates of one series share a row.

- **Approve** publishes at once. For sources that are not open to everyone, the screen asks first.
- **Reject** keeps a date off the calendar. **Back** returns it to pending. Either one on the **Published** tab takes the date off the public calendar, so it asks you to confirm.
- Tick rows to act on several at once: the bar with the buttons stays at the top of the screen.
- The list shows 50 rows at a time. **Show more** adds 50 and **Show all** draws the rest. A new search, filter or sort starts again at the first 50. The tick box in the header selects every row that matches, including the ones not drawn yet; the bar at the top says how many dates are selected.
- **Badges under a title** say what to look at before you approve. **Approved before** means other dates of the same series are already published. **Places differ** and **Descriptions differ** mean the dates of the series do not all say the same. **Mixed access**, **Eligibility-gated**, **Registration required** and **Unclassified** say who the source thinks may come; the screen asks before you approve those. A warning triangle is explained below.
- **Search:** words must all match; use `"a phrase"`, `-word` to leave something out, and `OR`.
- **Edited by its organization** under a title means an organization’s manager added, changed, withdrew or put back one of its dates. **Edit** lists what they did, with their name and the date. A listing a manager withdrew shows on the **Rejected** tab; **Back** returns it to pending, and the manager cannot put back one you rejected.
- In **Edit**, a locked field is not overwritten by the next collection. A warning triangle means the source has changed since.

## Held posts and safety settings {#help-admin-safety}

**Safety** in the sidebar (People and safety) has three screens: **Held posts**, **History** and **Settings**. Administrators see all three. A person who has been given the review permission sees Held posts and History, and one who has been given the settings permission sees Settings as well.

- **What is held.** Two things hold a text. The first: text from an account less than 24 hours old, or with fewer than 3 posts kept, that holds an email address, a web address or a phone number. It is looked for in topics, replies, photo captions, questions to the organizers, event feedback, requests to join (the note and the answers), profile introductions and introductions in a group. Administrators, reviewers and anyone who runs or moderates a group are not checked. The hours and the number of posts, and which of these kinds are checked, are on the Settings screen. The second: text from any account except an administrator or reviewer that holds one of the offensive words on the list under Settings (see **Offensive words**). Both are checked in the same places, and the queue names the reason of each held item.
- **What the author sees.** The text looks posted, to the author only. No one else sees it, it sends no notice or email (a held question does not reach the organizers and a held request to join does not reach the leaders until it is approved), it adds nothing to counts, and the author is told nothing when it is approved or not approved. A profile introduction or an introduction in a group that is held leaves the old text live for everyone else and shows the new text to its author. If the author changes a held item to text that is not held, it goes up at once and is listed as **Replaced by its writer**.
- **Approve.** The item appears with the time it was first written. A topic then bubbles to the top of the topic list, and the notices and mentions it would have sent go out; a held question is mailed to the organizers, and a held request to join is announced to the leaders. A photo whose group also holds posts then waits for the group's leaders. A reply to a held topic is released with its topic.
- **Do not approve.** The post stays hidden. It counts toward the author’s limits like a removal. **Also suspend the account** suspends the sign-in; the author is not told. A decision can be undone with **Put back in the queue** while the item is listed under Not approved.
- **Deciding several at once.** Tick the boxes at the left of waiting items, then use **Approve selected** or **Do not approve selected**.
- **Email.** See [Emails](#help-admin-email). The email has no post text in it.
- **History.** Every decision and every change to the settings, with who did it, who it was about, the group and the note. Filter by what was done, by who did it (name or email), by the person it was about, by group, by dates and by words in the note. The second tab lists what group leaders and moderators did in their groups, with the same filters.
- **Giving the permission.** On a person’s screen under **Accounts**, the panel **Held posts and safety settings** gives or takes back the two permissions. Each grant and withdrawal is written to the History. Anyone holding the review permission is asked for the emailed sign-in code, as administrators are. Administrators have both permissions already.
- **Settings.** The posting limits for new, established and trusted accounts, the thresholds for moving up, the limits on joining with a code, where contact details are looked for, and the patterns that find them. The screen shows the most one person could post in a minute, an hour and a day under the numbers on it. Each change is written to the History with the numbers before and after, and **Put the settings back as they were before this** in the History restores them. **Put back the starting values** returns a group of settings to those shipped with the site. **Try some text** shows what the saved patterns find in a text, and whether a draft pattern matches it, without posting or saving anything.
- **Offensive words.** A list on the Settings screen, one word or phrase a line, switched on or off as a whole. Whole words are matched, so “ass” is not found in “class”; a word that ends in * also matches longer words (“fuck*” finds “fucking”). Capitals, repeated letters, dots or dashes between letters, letters spaced apart and digits used for letters (“sh1t”) are read through. A word takes 3 to 40 letters or digits, and the list holds up to 300. The starting list has common profanity and no slurs; add the ones you want held. A group leader’s or an established member’s post that holds a word is held in the same silent way. The **Try some text** box on the Settings screen also shows whether a word is found.
- **Patterns.** A pattern is saved only if it matches every example under Must match, none under Must not match, and finishes quickly on long text. A pattern cannot match an empty text.
- **Not shown to members.** Members are never told what the limits are. A member who meets one is told they are doing that too often and about how long to wait.
- **Group owners and co-organizers.** They see the held items of their own group, with the person and the reason, on the group’s Moderation screen under **Held for review**, and may approve or not approve each one. They are told on their Groups page that items wait. An administrator’s decision and a leader’s decision are both in the History with the name of who decided. Members of another group, and group moderators who are not owner or co-organizer, do not see them. A profile introduction is not tied to a group and is seen by administrators and reviewers only.
- **Not covered yet.** Contact details and offensive words are not looked for in the names of groups, in notes a leader writes, in messages and announcements from leaders, in a person's name, in the text of a report or an appeal, in answers to an event's questions or in guests' names.

## Submissions and your own events {#help-admin-submissions}

**Submissions** holds what the public sent in. **Approving publishes at once.** Rejecting a submission already approved, or marking it as spam, also takes its event off the public calendar, after asking. Approving it again publishes the same event, as it now reads. **Clip an event** adds one yourself, published or saved under **My drafts**. That screen also has a bookmarklet: drag it to your bookmarks bar, then click it on an event's page to fill in the form from that page.

## Emails {#help-admin-email}

**Emails**, under **Site content**, shows each email the site sends: when it goes, who gets it, its limits, and how it arrives. Only administrators see it.

- **Finding one.** The list is in sections. The search box looks at the names, the subjects and who gets them. Each email has a number, such as E12, that does not change.
- **Reading one.** Open an email to see it as it arrives, at the width of a computer or a phone, or its plain-text version, which some mail programs show instead. Where an email has several versions, such as one for a member and one for someone outside the group, choose the version above the preview.
- **What is filled in.** The table under the preview lists the parts that change from one email to the next, such as a name or a date, with the sample used.
- **Replies.** The site sends from one address that is not meant for answers. A reply goes to an address that fits the email: one for accounts and sign-in, one for groups, and one for artists and page owners. Each email's page says which.
- **Samples.** Names, dates and codes in a preview are samples, and its links do nothing. Looking at an email sends nothing.

### Switching an email off {#help-admin-email-switch}

Five emails can be switched off for the whole site, on the email's own page: **New event**, **You are going**, **Reminder the day before**, **Someone started a conversation** and **New reply in a conversation**. The page says what people miss while it is off.

- An email that is off is not sent, by itself or in the daily summary. What was waiting is dropped. When you switch it on again, it is sent from then on, and nothing that was missed is sent late.
- The list of emails marks it **Off**, with who switched it off and when. The email's page keeps the history.
- Members see in their email choices that the site is not sending it at present. Their choices are kept.
- Someone whose request to come to an event is approved is told in any case, also while **You are going** is off.
- The other emails have no switch, because someone would be locked out, travel to a cancelled event, or wait for an answer that was given.

### Changing the words of an email {#help-admin-email-words}

Open an email and choose **Change the words**. The preview beside or below the boxes follows your typing.

- **Drafts.** **Save draft** keeps your changes on the site, so they are there after you sign out and in again, and on another device. People keep getting the current words until you choose **Publish**. An email has one draft, which other administrators see too.
- **Undoing.** **Discard changes** drops the draft and what you have typed, and brings back the current words. **Use the original words** goes back to the words the site came with. Under **History**, **Bring back** puts earlier published words in the draft.
- **Text.** The larger boxes have headings, bold, italic, lists, quotes, links and a line across. The two buttons at the right of the toolbar switch between the formatted view and Markdown. A quote is drawn as a shaded box, as around the details of an event. Pictures and tables are not available.
- **Parts that are filled in.** A name in braces, such as {group}, becomes the real thing when the email is sent. Choose one from **Insert**, or type it. Some have to stay, such as the link to a person's email choices; the table under the boxes says which.
- **Links** go to this site only.
- **Checking.** A problem is described in red under its box, and the email cannot be published until it is put right. **Send me a test** sends what is in the boxes to your own address and to nobody else.
- **Two people at once.** If another administrator has changed the same email since you opened it, your change is refused and nothing is overwritten. Copy your text, open the screen again and put it in.
- **Shared phrases**, at the top of the list of emails, are short pieces that several emails use, or that depend on a number, such as "one new thing" and "3 things". A change to one shows in each email that uses it.
- **Protected emails.** An email that carries a code or a personal link, or that is about the safety of an account, can be changed too, and so can the phrases in it, such as the shared greeting. Publishing a change, or going back to the original words, asks for your password, and the other administrators get an email that says which email it was and who changed it. If you are the only administrator, that email comes to you. Drafts and tests work as usual. The code, how long a link works, and who sent an invitation have to stay in the text.
- **The one that cannot be changed** is that email to the administrators, so that it can be relied on.
- **Download changed words** gives you a file of the published words and the drafts.

### The emails that come to you {#help-admin-email-yours}

Under **Settings**, **Staff email**, you choose whether you get the ones that say something is waiting: event submissions, art, the daily list of reports, and held posts. What waits is counted in the sidebar in any case. If nobody else gets one of them, you cannot turn it off, and the box says so. If everyone who wanted one has left, it goes to everyone who can act on it. The others below come to every administrator.

- **Event submissions:** one email at 8:07 AM Pacific on days when any are waiting.
- **Art:** one when an artist sends something for review.
- **Reports:** one for each new report in Groups, and one at 8:12 AM Pacific on days when any are still waiting.
- **Held posts:** one when a post is first held, then at most one an hour while any wait, and a reminder after a post has waited a day. It gives a count, the age of the oldest and a link, and never the text of a post.
- **Appeals:** one when a member appeals a decision.
- **Account deletion:** one when a person asks for their account to be deleted.
- **Protected emails:** one when another administrator changes the words of an email that carries a code or a personal link, or that is about the safety of an account.

## Places, feeds and channels {#help-admin-places}

- **Places:** change an address and leave the two numbers, and the map point is looked up again. The access boxes (step-free entrance, restrooms, parking, seating, shade, noise, languages, notes) record what is known of the place. A group's event at this place shows them when the event says nothing about access itself, and a group that picks the place with **Use a place** starts from them.
- **Feeds:** each row shows the feed's kind, how many events are upcoming and how often it is collected, or "not collected automatically". **Web page** is the address used for "Source calendar" links; change it and choose **Save**, and it applies to the feed's events at once. **Open** shows the saved address in a new tab. A feed with no usable web page says so: its events show no link unless they carry their own address.
- **Channels:** only an active channel is public. **Status** is Draft (being set up), Active (listed on the public Channels page), Inactive (temporarily hidden) or Archived (retired, kept for history); **Sort order** lists lower numbers first. Events in its ticked categories belong to it automatically; curators add or remove single events.

## Monitoring {#help-admin-monitoring}

The status dashboard reads a health report from the site, and Healthchecks.io sends mail if scheduled jobs stop. A page's dates are the quickest check that its data is current.
