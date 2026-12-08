# Dead Ignite `services/api` demo folder — owned by the v1.1 backend swap, not now


- **Status:** open — **parked for v1.1** (PRD-3). Not scheduled; no user-facing or urgency backing.
- **First raised:** 2026-07-17, `/lead` advisory session (Farrel)

`app/services/api/` is stock Ignite boilerplate: the apisauce `Api` class fetching the React Native
Radio podcast RSS feed (`getEpisodes()`, `EpisodeItem`, `ApiFeedResponse`, `simplecast.com`). Its only
consumers live under `ignite/demo-files/`; **nothing in `app/` imports it.** The `apisauce` dependency
exists solely to feed this demo path.

It is *not* the same layer as `app/services/rentals/` — that is the **Supabase connector seam** (the
`docs/02` §3 contract), which every screen imports and which is deliberately organised per domain.
Folding the connectors into `services/api` was considered and **rejected**: it would put Supabase-client
code into an HTTP/apisauce-named folder, change ~15 screen imports for zero behaviour, and erode the
one boundary the architecture most wants to keep stable.

**Why v1.1 owns this, not now.** The v1.1 bespoke backend (PRD-3) will most likely be a **separate repo
or a sibling `apps/backend` workspace on its own deployment** — not code inside the mobile app. That
means the mobile app *will* need a real HTTP api-call service to reach it. So `services/api` is best
understood as the **empty skeleton of that future mobile HTTP client**, not a mislocated folder today.
When v1.1 lands, the connectors in `services/rentals` keep their signatures and call this HTTP client
underneath; until then the folder is inert.

**Decision (Farrel, this session):** leave it. When v1.1 starts, either delete `services/api` + drop
`apisauce` and build the client fresh, or repurpose the folder as that client. No action before then.
