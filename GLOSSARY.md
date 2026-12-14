# Client tracking

Recognizes the same browser across visits and keeps key/value data about it between visits.

## Language

**Client**:
A browser the application recognizes across visits, identified by its client id.
_Avoid_: user, customer, session

**Client id**:
The identifier of a client. It's opaque to the application and the same on every visit.
_Avoid_: visitor id, tracking id

**Current client**:
The client the request being handled belongs to. It's the source of truth for the client id, and the client cookie always follows it.
_Avoid_: resolved client, active client

**New client**:
A client that the request introduced: a client context made up its client id, e.g. because the request had no valid client cookie. Its metadata is stored only when its client cookie is stored, because no later request could recognize it otherwise.
_Avoid_: anonymous client (that's a different term), first-time visitor

**Anonymous client**:
A client created where there is no request, e.g. in a console command or a worker. Its client id is never stored.
_Avoid_: new client, default client

**Client cookie**:
The cookie that carries a client's id together with its first-seen and last-seen timestamps.
_Avoid_: client id cookie, tracking cookie

**First seen**:
When the client id in the client cookie was first issued. It starts over when the current client's id differs from the cookie's.

**Last seen**:
When the client was last seen, i.e. the latest request that refreshed its client cookie.

**Metadata**:
Key/value data kept per client between visits, each key with an optional expiry.
_Avoid_: attributes, properties, client data

**Changed metadata**:
Metadata whose values or expiry times differ from what was loaded, including expired keys that were dropped. Setting a key to the value and expiry it already has is not a change. Only changed metadata is stored.
_Avoid_: dirty metadata, modified metadata

**Touch**:
To record that a returning client is still in use, so its stored metadata isn't pruned. A client is touched on its first request of each calendar month, unless its metadata changed, which records it anyway.
_Avoid_: ping, heartbeat

**Prune**:
To delete the stored metadata that no client cookie can reach anymore: rows not updated within the client cookie's lifetime plus 31 days.
_Avoid_: purge, garbage-collect, clean up
