# MotoTrax — Architectuur

Korte referentie voor de hybride architectuur (Type C): Filament admin + Sanctum REST API.

## Lagen

- **Models** (`app/Models/`) — Eloquent records, casts, scopes en accessors. Geen business logic.
- **Services** (`app/Services/`) — orchestrators. Bevatten business logic en zorgen dat controllers dun blijven (CLAUDE.md STOP-regel #11).
- **Form Requests** (`app/Http/Requests/`) — validatie + autorisatie via policies (CLAUDE.md).
- **API Resources** (`app/Http/Resources/`) — output transformatie voor JSON responses.
- **Policies** (`app/Policies/`) — autorisatie per actie/model (auto-discovery via Laravel 13 conventie).
- **API Controllers** (`app/Http/Controllers/Api/`) — delegeren naar services + resources.
- **Filament Resources** (`app/Filament/Resources/`) — admin UI; deelt services met de API om logica niet te dupliceren.

## User-profiel flow (MVP-008)

```
PATCH /profile  (web, Breeze)
  ProfileUpdateRequest (name, email, location?, motor_type? [enum MotorType], avatar? [image ≤2 MB], remove_avatar?)
    └─ ProfileController@update → ProfileService::update(User, $request->profileAttributes())

/admin/profile  (Filament, App\Filament\Auth\EditProfile)
  FileUpload slaat zelf op in avatars/ → EditProfile::handleRecordUpdate → ProfileService::update(User, $data)

ProfileService::update
  ├─ avatar = UploadedFile → store('avatars', 'public'); pad → overnemen; null → weghalen; ontbreekt → ongewijzigd
  ├─ e-mail gewijzigd → email_verified_at = null
  ├─ oude avatar-bestand verwijderd zodra de avatar wijzigt
  └─ opslaan van de user mislukt → net opgeslagen upload weer verwijderd (geen weesbestand)

DELETE /profile  (web, Breeze)
  wachtwoordcheck → ProfileController@destroy → ProfileService::delete(User)
    └─ user-record verwijderd, daarna het avatarbestand op de public disk
```

- `User::avatar_url` geeft de publieke URL of `null`; zonder avatar toont de web-UI initialen (`<x-user-avatar>`), zonder externe dienst.
- Filament toont de avatar via `HasAvatar::getFilamentAvatarUrl()`; zonder avatar tekent `App\Filament\AvatarProviders\InitialsAvatarProvider` de initialen lokaal als SVG-data-URI (geen ui-avatars.com).

## Feed & Social flow (MVP-005)

```
POST /api/posts  (Sanctum auth)
  StorePostRequest (content, type, route_id?, maintenance_log_id?)
    ├─ Cross-field validatie: route_share → route.is_public=true; maintenance → eigendom log
    └─ PostController@store → FeedService::createPost(User $author, array $data)
          ├─ Post::create(...)
          └─ [type=route_share] FeedService::dispatchRouteShared
                  └─ Notification::send(alle andere users, RouteSharedNotification)
                         └─ ShouldQueue → database channel → notifications tabel

GET /api/feed  (Sanctum auth)
  PostController@index → FeedService::feed(int $perPage)
    └─ Post::query()->forFeed()   (scope: with user/route/maintenanceLog + latest())
         └─ paginate($perPage)   (per_page in:10,25,50 default 25)
               └─ PostResource::collection(...)
                     └─ route-privacy filter in PostResource::routePayload()
                           route=null als is_public=false én viewer ≠ eigenaar
```

### Feed-endpoints

| Methode | URI                                  | Naam                        | Auth    | Doel                                    |
|--------:|--------------------------------------|-----------------------------|---------|------------------------------------------|
| GET     | /api/feed                            | api.feed.index              | Sanctum | Gepagineerde tijdlijn (alle posts)       |
| GET     | /api/posts/{post}                    | api.posts.show              | Sanctum | Enkelvoudige post + privacy filter       |
| POST    | /api/posts                           | api.posts.store             | Sanctum | Aanmaken post (text/route_share/maint.)  |
| DELETE  | /api/posts/{post}                    | api.posts.destroy           | Sanctum | Verwijderen eigen post (PostPolicy)      |
| GET     | /api/notifications                   | api.notifications.index     | Sanctum | Ongelezen + recente notificaties (max 50)|
| POST    | /api/notifications/{id}/read         | api.notifications.read      | Sanctum | Markeer één notificatie als gelezen      |
| POST    | /api/notifications/read-all          | api.notifications.read-all  | Sanctum | Markeer alle notificaties als gelezen    |

### Privacy & Autorisatie (Feed)

- `PostPolicy::delete` → alleen eigenaar (`user_id === auth.id`).
- Andermans route_share post blijft zichtbaar in feed, maar `route`-payload wordt `null` als `route.is_public=false` en viewer ≠ eigenaar (filter in `PostResource`).
- Filament-panel: posts, routes en onderhoudslogs verwijderen, los of in bulk, kan alleen de eigenaar (of een admin); bewerken ook. De postlijst laat de naam van een privé-route leeg voor wie die route niet mag zien.
- Notificaties zijn per-user — `NotificationController` queryt altijd `$request->user()->notifications()`.

### Notificatie-payload (database channel)

```json
{
  "post_id": 42,
  "route_id": 7,
  "route_name": "Eindhoven Loop",
  "actor_id": 3,
  "actor_name": "Marc"
}
```

Zie ook [ADR 0003](adr/0003-notification-fanout-all-users.md) voor de fanout-keuze.

---

## GPX-flow (MVP-004)

```
Upload (.gpx)
  ├─ API: POST /api/routes  (Sanctum auth)
  │   StoreRouteRequest → RouteController@store → RouteService::createFromUpload
  │       ├─ GpxParser::parseFile → GpxParseResult (distance, bbox, waypoints, …)
  │       └─ Storage::disk('local') → Route::create(parsed metadata)
  │
  └─ Filament: admin/routes/create
      FillsGpxMetadata trait roept dezelfde GpxParser aan in mutateFormDataBeforeCreate.
```

### Endpoints

| Methode | URI                          | Naam                | Auth      | Doel                                   |
|--------:|------------------------------|---------------------|-----------|----------------------------------------|
| GET     | /api/routes                  | api.routes.index    | optioneel | Public + (auth) eigen privé routes     |
| GET     | /api/routes/{route}          | api.routes.show     | optioneel | Detail + GeoJSON LineString preview    |
| GET     | /api/routes/{route}/gpx      | api.routes.gpx      | optioneel | Streamed download origineel `.gpx`     |
| POST    | /api/routes                  | api.routes.store    | Sanctum   | Upload + auto-parse                    |
| PUT     | /api/routes/{route}          | api.routes.update   | Sanctum   | Metadata bijwerken (eigenaar)          |
| DELETE  | /api/routes/{route}          | api.routes.destroy  | Sanctum   | Verwijderen + GPX uit storage          |

### Privacy

- `is_public = false` (default) → alleen eigenaar kan `show`, `download`, `update`, `delete`.
- `is_public = true` → leesacties open voor iedereen, mutaties alleen voor eigenaar.
- Autorisatie via `RoutePolicy` (`view`, `download`, `update`, `delete`).

### Storage

- Disk: `local` (private, niet via `asset()` bereikbaar).
- Directory: `gpx/`.
- Toegang loopt **altijd** via `RouteController@download` zodat de policy gerespecteerd wordt.

## Google Maps deeplink (#20)

```
Upload (.gpx)
  GpxParser::parseFile -> GpxParseResult
        |
        v
  RouteService::mapWaypointsFor
        └─ WaypointReducer::reduce(points, max: 9)
              └─ LineSimplifier in een lus, tolerantie verdubbelt
                 tot er hoogstens 9 tussenpunten over zijn
        |
        v
  routes.map_waypoints (json)

Weergave
  RouteService::googleMapsUrl(route)      (leest geen bestand, alleen kolommen)
        └─ GoogleMapsLinkBuilder::build(start, end, waypoints, max)
              |
              ├─ RouteResource            -> google_maps_url (null zonder coordinaten)
              └─ resources/views/routes/show.blade.php -> knop onder de kaart
```

De pins worden bij de upload berekend en opgeslagen, niet per request afgeleid: `RouteResource`
bedient ook de lijst-endpoint, en die mag geen GPX-bestand per route openen. Via de API
verandert het GPX-bestand na de upload niet. Vervangt een beheerder het in Filament, dan vult
`EditRoute` via `FillsGpxMetadata` de pins opnieuw, dus de opgeslagen pins verouderen niet.

Bestaande routes krijgen hun pins via `php artisan routes:backfill-waypoints` (idempotent,
`--force` herberekent ook gevulde routes).

Keuze en beperkingen: zie [ADR 0005](adr/0005-google-maps-deeplink-boven-kml-export.md).

## Map Preview (MVP-004b)

### Datastroom

```
Route (DB)
  ├─ Filament Edit-pagina  (/admin/routes/{id}/edit)
  │   ViewComponent::make('filament.route.map-preview')
  │       └─ RouteService::toGeoJson(route) → JSON inline in Blade
  │           └─ <x-route-map> → <div data-route-map> + <script type="application/json">
  │                └─ route-map.js → Leaflet kaart, polyline + start/end markers
  │
  ├─ Filament View-pagina  (/admin/routes/{id})
  │   Identiek aan Edit — zelfde Schema component, read-only context.
  │   Create-pagina toont géén kaart (visible: operation !== 'create').
  │
  └─ Publieke web-pagina  (/routes/{id})
      RouteController@show → abort_unless($route->is_public, 404)
          └─ view('routes.show') met <x-route-map :geojson="$geojson" />
```

### Kaart-component `<x-route-map>`

Herbruikbare Blade-component (`resources/views/components/route-map.blade.php`):
- Roept `RouteService::toGeoJson()` aan als `$geojson` niet meegegeven is.
- Bij ontbreken van GPX/track: toont placeholder "Geen track beschikbaar."
- Inline JSON via `json_encode(..., JSON_HEX_TAG | JSON_HEX_AMP | ...)` — geen `{!! !!}` op user-data.
- Tile-config uit `config/map.php` als `data-*` attrs → uitgelezen door `route-map.js`.

### JavaScript bundle

`resources/js/route-map.js` (eigen Vite entry, **niet** gebundeld met `app.js`):
- Auto-discovery: initialiseert alle `[data-route-map]` elementen na `DOMContentLoaded` en na Livewire `navigated`/`update` events.
- Leest GeoJSON uit `<script type="application/json">` payload binnen het container-element.
- Rendert Leaflet `L.geoJSON` polyline (rood, weight 4) + start (groen) / eind (rood) divIcon markers.
- `map.fitBounds(trackLayer.getBounds(), { padding: [24, 24] })` voor automatische zoom op bbox.
- Bundle-size: 150 KB / **44 KB gzipped** (voldoet aan DoD < 100 KB gzipped).

### Tile provider

Geconfigureerd via `config/map.php` (env-overrideable — zie ADR 0002):
- Default: OpenStreetMap raster tiles `https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png`
- Switch zonder code-wijziging via `MAP_TILE_URL` + `MAP_TILE_ATTRIBUTION` + `MAP_TILE_HOSTS` env-vars.

### Endpoints (web)

| Methode | URI              | Naam         | Auth      | Doel                                        |
|--------:|------------------|--------------|-----------|---------------------------------------------|
| GET     | /routes/{route}  | routes.show  | geen      | Publieke kaartpagina (alleen is_public=true) |

### Security publieke pagina

- `abort_unless($route->is_public, 404)` — privé routes geven 404 (niet 403, geen existence-leak).
- `throttle:60,1` rate-limit per IP.
- `AddRouteMapCspHeader` middleware: `default-src 'self'`, `img-src`/`connect-src` whitelist tile-host(s), `frame-ancestors 'none'`.
- Blade output via `{{ }}` (escaped) — geen `{!! !!}` op user-controlled velden.
- GeoJSON via `JSON_HEX_TAG | JSON_HEX_AMP` — geen `</script>` injection mogelijk.

### Preview / GeoJSON

- `RouteService::toGeoJson(Route)` herparseert het opgeslagen bestand.
- Bij meer dan `RouteService::SIMPLIFY_THRESHOLD` (2000) punten: Douglas–Peucker simplificatie met tolerance `0.0001°` (~11 m).
- Output is een GeoJSON `Feature` met `LineString` geometry; coördinaten in `[lng, lat]` volgorde (GeoJSON-spec).

### Validatie / fallbacks

- Bestand: `mimes:gpx,xml`, max 10 MB.
- Inhoud: minstens één `<trkpt>` — anders 422 `Invalid GPX file.`.
- Distance: haversine sum over `<trkpt>` met aardstraal 6371.0088 km.
- Estimated time: prefereer `<time>`-stempels; bij ontbreken fallback op gemiddelde 60 km/u (`RouteService::DEFAULT_AVERAGE_SPEED_KMH`).
- XML wordt geladen met `LIBXML_NONET` (geen externe entiteiten / netwerktoegang) ter bescherming tegen XXE.

## Frontend build (#32)

Vite met Tailwind 4 via `@tailwindcss/vite`. Er is geen `tailwind.config.js` of `postcss.config.js`; de configuratie staat in `resources/css/app.css`. Zie [ADR 0006](adr/0006-tailwind-4-via-vite-plugin.md).

## API Layer (MVP-006)

De REST API is geversioneerd onder `/api/v1` (route-namen `api.v1.*`; zie [ADR 0004](adr/0004-api-versioning-v1.md)). Alle responses lopen via Eloquent API Resources; foutresponses voor `api/*` worden als JSON gerenderd (`shouldRenderJsonWhen` in `bootstrap/app.php`).

### Rate limiting
- `RateLimiter::for('api')` — **60 req/min** per user (auth) of per IP (gast); geldt voor de hele `/api/v1`-groep.
- `RateLimiter::for('api-write')` — **20 req/min** op alle schrijf-endpoints (POST/PUT/DELETE).
- Overschrijding → `429` met `Retry-After` + `X-RateLimit-*` headers.

### CORS
- `config/cors.php` — `paths: ['api/*']`, `allowed_origins` env-gedreven (`CORS_ALLOWED_ORIGINS`, default `*`), token-based (`supports_credentials: false`).

### Endpoints (`/api/v1`)

| Methode | URI | Auth | Limiet |
|--------:|-----|------|--------|
| GET | `/users` | optioneel¹ | api |
| GET | `/user` | Sanctum | api |
| GET | `/bikes` | optioneel | api |
| POST/PUT/DELETE | `/bikes[/{bike}]` | Sanctum | api-write |
| GET | `/routes`, `/routes/{route}`, `/routes/{route}/gpx` | optioneel | api |
| POST/PUT/DELETE | `/routes[/{route}]` | Sanctum | api-write |
| GET | `/feed`, `/posts/{post}` | Sanctum | api |
| POST/DELETE | `/posts[/{post}]` | Sanctum | api-write |
| GET | `/notifications` | Sanctum | api |
| POST | `/notifications/{id}/read`, `/notifications/read-all` | Sanctum | api-write |

¹ `GET /users` lekt **geen** e-mailadressen of locaties: `email` en `location` verschijnen uitsluitend in het record van de ingelogde gebruiker zelf (`UserResource`). `motor_type` (`{value, label}` of `null`) en `avatar_url` zijn publiek. `GET /user` geeft hetzelfde `UserResource` terug (geen `is_admin` of ruw avatar-pad).

### Postman
- Collectie: `docs/MotoTrax/api/mototrax.postman_collection.json` (zet `base_url` + `token`).
