# Timekeeper for Windows

Run a private Discord timer bot for one server and one text channel from your own Windows PC. This edition has the same 40 slash commands as the hosted edition. Node.js connects to the Discord Gateway. The local PHP command-line engine handles timers, storage and scheduling. No website, public endpoint, database or cron job is needed.

**Start with your own Discord app and a clean copy of this repository.** The PC must stay awake, online and running the bot for commands, dashboard updates and notifications. Timers use timestamps and catch up when you restart. A missed afternoon anniversary is not replayed at night.

## 1. Prepare the PC

1. Copy this project into a writable folder such as `Documents\Timekeeper`. Keep the `engine` folder beside `Start.cmd`. Do not use another person's configured installation.
2. After creating your Discord app below, double-click **Start.cmd**. On a new installation it also runs setup. Use **Setup.cmd** instead to configure without starting or to change Discord settings.
3. If Node.js with npm or 64-bit PHP is missing, the launcher lists the required packages. Type **Y** to let [Windows Package Manager (WinGet)](https://learn.microsoft.com/en-us/windows/package-manager/winget/install) install them. It uses the exact package IDs `OpenJS.NodeJS.LTS` and `PHP.PHP.NTS.8.4` from the winget source. Windows may ask for administrator approval, dependencies or license acceptance. Declining stops setup before your settings are changed.
4. The launcher checks PHP extensions and installs the locked Discord libraries before requesting credentials. Working installations are reused. The automatic path targets Windows 10/11 x64 with WinGet. Internet access is required for downloads.

### If automatic installation is unavailable

- Update [App Installer](https://apps.microsoft.com/detail/9nblggh4nns1) or install the missing tools manually and rerun Start.cmd. If Windows has not refreshed PATH, close the window and reopen it.
- Use [Node.js LTS](https://nodejs.org/en/download) with npm. The minimum for the current libraries is Node 18. Prefer a supported LTS release.
- Use [PHP for Windows](https://windows.php.net/download/) x64, such as PHP 8.4 NTS, with zlib and mbstring. Put the full distribution on PATH or in `runtime` beside Start.cmd, including `runtime\php.exe` and `runtime\ext\php_mbstring.dll`. The launcher tries to load mbstring automatically. For a custom installation, enable it in php.ini. Install the [Microsoft Visual C++ x64 runtime](https://aka.ms/vs/17/release/vc_redist.x64.exe) if required.
- If Windows blocks a downloaded script, verify the project source before using the Unblock option in the file properties of Timekeeper.ps1. Follow your organization's software policies.
- To check prerequisites without installing anything or starting Discord, run `powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File .\Timekeeper.ps1 -Mode Check` from the project folder.

## 2. Make a Discord app

1. In the [Discord Developer Portal](https://discord.com/developers/applications), create a dedicated application. On **Bot**, obtain the bot token and keep it private. Resetting a token invalidates the old one.
2. Leave **Interactions Endpoint URL** empty in General Information. This edition receives commands through the [Discord Gateway](https://docs.discord.com/developers/interactions/receiving-and-responding). Do not run a hosted scheduler and this bot for the same application at the same time.
3. Enable **Guild Install** and use the `bot` and `applications.commands` scopes. Invite the bot to your server. If using a private app, set the default install link to None and generate your own invite in OAuth2 → URL Generator. See [Discord's installation guide](https://docs.discord.com/developers/quick-start/getting-started).
4. In the target text channel, grant View Channel, Send Messages, Embed Links, Read Message History, Pin Messages and Attach Files. Members need Use Application Commands. The bot needs no administrator permission or privileged intents.
5. In Discord, turn on User Settings → Advanced → Developer Mode. Right-click the server and channel to copy each ID. You need the server ID, channel ID and bot token. No application ID or public key entry is required.

## 3. Start Timekeeper

**Profile option:** Keeping `engine\timekeeper.png` requests a one-time change to the bot username, avatar, application icon and description. To keep your own branding, move that file outside the engine folder before starting. The first update may take two minutes.

1. Double-click **Start.cmd** and approve any missing prerequisites. Enter the server and channel IDs. Paste your own token once and press Enter. The hidden input may show only one asterisk. Windows saves the token for your Windows account in `settings.xml`.
2. Choose **Y** to start minimized when you sign in to Windows, or press Enter to leave automatic startup off. Start.cmd connects to Discord and registers the 40 server commands. Leave the window open. Look for the Ready line. Registration retries after interruptions.
3. Try `/streakhelp` in the configured channel for the private guide. A member with Manage Server can start a timer with `/setstreak name:Example direction:Count up`. This posts publicly.
4. Try `/streakp name:Example` and `/streakpreview name:Example` privately. Run `/dashboard` to enable the shared display. Fresh installs start with the dashboard off. Allow a minute for updates and a little longer for custom graphics.

To change automatic startup, run **Setup.cmd**, press Enter to keep your Discord settings, then choose Y or N. This applies only to your Windows account. Setup manages its own shortcut in Win+R → `shell:startup`. If you already created a shortcut manually, manage that shortcut there. Keep the project folder in place. Stop the bot with Ctrl+C in its window. A second instance for the same server will exit.

## Features and visibility

| Public command | Private equivalent | Result |
| --- | --- | --- |
| `/streak` | `/streakp` | One timer |
| `/streaks` | `/streaksp` | Active timers |
| `/streakstats` | `/streakstatsp` | Lifetime statistics |
| `/streakrecord` | `/streakrecordp` | Personal best |
| `/streakhistory` | `/streakhistoryp` | Completed runs |
| `/streakcompare` | `/streakcomparep` | Run comparisons |

- **Dashboard.** Every minute the bot refreshes the display. At 2 PM Eastern it checks whether to silently repost and pin it. Discord can still issue a pin notice. Countdowns announce when they finish. Keep the bot running for timely alerts.
- **Achievements.** Monthly milestones follow the original Eastern start time. Anniversary announcements are scheduled for 2 PM Eastern on that date. Bronze, Silver, Gold and Platinum begin at months 1, 2, 3 and 4. Diamond I, II and III begin at 6, 9 and 12 months. Special awards recognize 100, 365 and 1,000 elapsed days. Use /streakcalendar, /streakbest and /streakyear.
- **Appearance.** Preview five themes with /streakpreview. Use /streakstyle for the theme, bar, timer manager and participant. The locks-to-key bar works on countdowns. Metallic icons use Discord application emojis. Emoji, rename, pause and resume replies are private. Changes to the shared display are visible.
- **Messages.** Assign a timer manager by Discord @mention or user ID. Only that account can manage /keymessage and /milestonemessage through Discord. Omit the message to view it privately or enter clear to remove it. Confirm to publish the dashboard message or schedule the surprise for a month number or special day. Messages apply to the current run. Changing timer manager clears them. Local files and backups can contain message text.
- **Management.** The private /streakhelp guide lists permissions and visibility for every command. Use /streaksettings for announcement preferences and compact display, /streakhealth for the scheduler, /streaklog for changes and /exportstreaks for a private CSV. Routine changes and confirmations use the configured channel.

## Data, upgrades and recovery

Keep settings.xml, bot.log, imported data, backups and runtime files private. Share only a clean checkout. Never send another person your configured folder. The app, server and channel are bound to the installation after first run. Use a separate clean folder for a different destination.

- **Earlier Windows version:** Stop it and back up its folder. To migrate, copy your own timers.json and optionally its matching dashboard-CHANNEL_ID.json alongside Start.cmd before the first run. Only reuse a dashboard owned by the same Discord app in that channel. Start with your own settings. The new bot imports the files once if engine/state.json is absent and leaves the originals untouched. Older backup files remain separate. Keep the original folder for rollback.
- **Current data:** Timers and history live in engine/state.json. The bot keeps 14 daily and 30 pre-change snapshots in engine/backups. Copy these off the PC periodically. Use /streakrestore to select a snapshot and confirm replacement of timer data. It keeps the current dashboard and settings.
- **Optional history:** Place your own legacy-days.json (a list of positive integer day counts) or legacy-dates.json in engine. A dated example is `[{"start":"2025-01-01","last":"2025-01-03","days":3}]`. Use chronological, non-overlapping completed runs. Dated input takes precedence. Preview with /streaklegacy and confirm Apply to replace imported history for a timer. Avoid overlap with Discord results.
- **Troubleshooting:** If commands fail, check the endpoint is empty, the bot is online, the channel matches Setup.cmd and the required permissions are present. Check bot.log for errors. If you manually deleted registered commands, stop the bot and rename engine/registered.json before restarting. Keep the PC clock accurate. Check /streakhealth after a restart.

## Development

From a clean checkout run `npm ci --ignore-scripts` and `npm test`. Tests use temporary data and simulated Discord requests. No credentials are needed. The Windows adapter is in bot.js, desktop.js and engine/desktop.php. The timer engine is based on the hosted release at commit 80e9800. Windows uses local file paths and the Gateway in place of the HTTPS endpoint.
