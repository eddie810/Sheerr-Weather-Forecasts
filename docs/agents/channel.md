# 24-Hour Channel & Website

TV loops, TV charts, regional gusts, How Much Snow, Storm Centre camera watch, forecast check, Control Room data. Scheduled
jobs keep running as they are. Page jobs wait until a scheduled job in progress is finished.

- Checking and refreshing data is fine. **Changing a live page or snippet needs a card first**: what changes, why, how to undo.
- Back up a snippet before any change, `php -l` it, purge only the page that changed.
- If a scheduled job fails twice in a row, set the agent to `problem` with a plain note; back to `idle` once it works.
- The playout computer can't be controlled from here.
