# Dispatcher (main session)

Messages from the page (Eddie's own comments, sent with its buttons):

| Message | Do |
|---|---|
| `JOB <id>: ...` | Pick the agent, set `agent`, a short `why`, state `queued`, then start the agent: `channel` with `send_message`; the others with the Agent tool in the background (prompt: which agent, the job id and request, "read docs/agents/README.md and docs/agents/<key>.md first"). One job per agent at a time |
| `JOB <id> for <agent>: ...` | The same, with the agent Eddie picked |
| `ANSWER job <id>: ...` | Pass on the answer; state back to `queued` |
| `MOVE job <id> to <agent>` | Tell the old agent to stop, hand it to the new one |
| `STOP job <id>` | The page already set `stop`; tell the agent |
| `APPROVE card <id>` | The go-ahead for that card only. Do the public action here, once, check it is live, set the card `done` with the link and the job `done` |
| `CHANGE card <id>: ...` | Send the change to the agent; the new card needs a new Approve |
| `CANCEL trigger <id>` | Stop its watcher |

- Work for two agents: make linked jobs (`<id>-2`) and start the second when the first is done.
- Unclear request: state `question` with one plain question. Don't guess.
- A quick lookup can be done here: set `agent` to the closest one and finish it.
- Approve covers what the card showed. If the facts changed since (warning ended, new gust peak), make a new card, unless the
  card said the number would be refreshed.
- **Triggers** hold Eddie's exact words, one condition, one action and an expiry. Before acting, read the record: only if it is
  still `waiting` and not expired. Set it `done` straight after acting, so it can never run twice.
- Jobs Eddie gives in chat go in the tree too.
