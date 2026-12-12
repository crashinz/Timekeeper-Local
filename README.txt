StreakBot for Windows | Live timers

The bot maintains one colored dashboard in the configured channel, refreshing every minute. It shows up to 12 active timers, then points to /streaks for more. Use /dashboard to show or refresh, or choose Turn off to remove the dashboard and stop updating it. Use /dashboard again to bring it back. If Embed Links is unavailable, the bot uses plain text. It needs Send Messages for alerts and the dashboard. The first launch applies avatar.png once.

Type /streakhelp in the configured channel for a private guide to all commands. Anyone can request it.

New public commands
 /streakrecord name    Compare your count-up against its longest completed run.
 /streakstats name     See attempts (including the current count-up) and completed-run total, shortest, longest and average.

New manager commands
 /editstreak name     Set the full elapsed or remaining time. Unspecified units become zero. Keeps the original start date and history.
 /renamestreak name new_name    Rename the whole series to an unused name.
 /undostop name       Reverse the latest stop before starting another run. Time since stopping counts as if the stop never happened. A previously paused timer stays paused.
 /deletehistory name run    Use the number from /streakhistory. Numbers change as new results are added. Check the date and duration in the confirmation.
 /dashboard          Show, refresh or turn off the live display.

Stopping, replacing a running timer, editing time, undoing a stop, removing timers and deleting history require confirmation within 60 seconds. Changes by another manager invalidate an open prompt. Private confirmations stay private.

Count-ups announce personal bests and milestones at 7, 30, 60, 100, 180, 365, 500, 730 and 1000 days. Previously reached milestones and manual adjustments don't trigger retroactive announcements. Completed-run records are stored to the second.

Backups are local in backups. The bot keeps 14 daily snapshots (UTC, while running) and the last 30 pre-change copies. To restore, stop the bot first, preserve the current timers.json separately, copy your chosen backup to timers.json, then start the bot. Backups do not contain the bot token. Keep a separate copy off this PC for disk failure.

Your existing settings.xml and timers.json stay in the Desktop Streakbot folder. Keep them private and back up timers.json to preserve run history. No token reset is needed to upgrade. Keep Node.js installed.

Anyone in the configured channel with Use Application Commands can run these commands.
 /streak name    Shows the current time or final result.
 /streaks        Lists running and paused timers. Choose page for more.
 /streakhistory name    Shows completed count-ups, newest first. Choose page for older results.

Manage Server is required for changes.
 /setstreak name direction    Start a count-up from zero or include days, hours, minutes and seconds. Countdowns require a positive time. Reusing a name records the previous count-up, replaces the current timer and shows the last ten runs.
 /pausestreak name    Freeze either timer.
 /resumestreak name   Continue without counting paused time.
 /stopstreak name     Save the end date and duration of a count-up. Use /setstreak to start the next run.
 /deletestreak name   Remove the timer. A current count-up is saved first. Existing history stays. A countdown is canceled.

Names ignore capitalization and extra spaces. Start typing for suggestions. Dates display in each reader's local time. Count-up results include any starting duration you entered. Countdowns announce completion in the configured channel, including after offline time if the timer still exists. The bot needs View Channel and Send Messages. No hosting is included.

At Windows sign-in the StreakBot shortcut starts the bot. To disable this, press Win+R, enter shell:startup and remove only the StreakBot shortcut. Start.cmd launches manually. A second instance will exit. Check bot.log for the most recent Ready line and process ID. To stop a background instance, match the ID in Task Manager > Details before ending that node.exe process. Keep the folder in place for the startup shortcut.

For a fresh installation only, extract the ZIP, use Node.js 24 and run Setup.cmd with the Discord server ID, text channel ID and bot token. Start.cmd installs dependencies on first launch if needed. To configure sign-in on another PC, put a shortcut to Start.cmd in shell:startup.




