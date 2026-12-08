# No re-entrancy guard / in-flight state on destructive actions


- **Status:** open — low priority (admin-only surface)
- **First found:** v1.0.1, item 6

The hard-delete confirmations fire an async call with no spinner and no disabled state. The native
`Alert` dismisses on tap, so a double-fire is not realistically reachable — but on a slow connection
the screen sits idle with live buttons and no feedback, and in airplane mode nothing happens at all
(React Native's `fetch` never times out).

Only Farrel (admin) can reach these, which is why it has not been prioritised.
