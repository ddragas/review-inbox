# Shout About Us, faza 2: priprema (sastavljeno 7.12.2026.)

Izvor: samo javno dostupno, bez registracije i bez ključa: stranica /welcome, /llms.txt, /AGENTS.md, /openapi.json na
https://sau-sandbox-preview.shout-about-us-sandbox-api.workers.dev i indeks https://docs.shoutaboutus.com/llms.txt.
Ništa nije isprobano uživo. Sve dolje označeno „PROVJERITI” je pretpostavka iz dokumentacije, ne činjenica.

Pošteno prema naručitelju: u README ide rečenica „Before recording I read the public docs and AGENTS.md and sketched a plan;
the build, all API calls and all findings below happened during the recording.” Nalaz se u dnevnik upisuje tek kad ga na
snimci stvarno vidimo.

## 1. Zadatak (Cobi Emery, 7.12.2026.)

- Uloga: CTO restoranske SaaS platforme; odluka graditi na njihovom API-ju ili sam.
- 2 do 3 sata, snimka cijelog rada, rok po mogućnosti petak 11.12.2026.
- MVP, inbox recenzija za jednu lokaciju: popis, AI nacrt koji se uređuje, objava tek nakon „approve”, obrada odgovora koje pravila stranice blokiraju.
- Predati: snimku, kod + kratki README, dnevnik nalaza, ocjenu za direktora (graditi ili ne + 5 stvari za popraviti).
- Zapelo dulje od 15 minuta: zapisati i ići dalje.

## 2. Kako API radi (iz AGENTS.md i OpenAPI)

- Baza: <host>/api/v3, zaglavlje Authorization: Bearer <ključ>, Accept: application/json.
- Ključ: `sau_sandbox_<platform>_<random>`; platforma `forkline` = restorani (Google, DoorDash, Uber Eats, Grubhub, Tripadvisor). Svaki ključ ima svoju kopiju podataka.
- Hijerarhija: partner → account → location (`store`) → review site po lokaciji → recenzije.
- Tijek:
    1. GET /verify-token
    2. GET /partner/account/list, GET /partner/store/list?account_id=
    3. POST /store-review-site/list {store_id}: posting_status (active, in_progress, off, access_lost, offline), needs_connection, error_code/error_title/error_reason, fix_sheet
    4. POST /partner/report/review-response/feed {store_id, status, review_site_id, rating[], search, page, limit, sort_field, sort_by, updated_since, include_removed}
    5. POST /account/generate-ai-response {store_id, review_id, tone, style, owner_instructions} → response_text, ai_review_response_id, remaining, overage
    6. POST /response/save {review_id, response, ai_response_id} → samo stavlja u red
    7. GET /response/get/review?review_id= → response.status pending → complete | error (nekoliko sekundi)
    8. GET /response/delete?response_id=
    9. GET /account/ai-responses?review_id= (povijest nacrta)
- reply_rules na svakoj recenziji: min_length, max_length, ai_max_length, reply_window_days, can_reply, can_delete, block_reason (reply_window_closed, reply_already_sent, reply_rejected).
- Granice: DoorDash 280 znakova / 7 dana / jedan odgovor; Uber Eats 600 / 7 / jedan; Grubhub 1000 / 14 / jedan; Google 4096 / bez roka. Zadano 1000. Bez poveznica (http, https, www, domena).
- Greške save: 422 errors.reply_rule.code (response_too_long, response_too_short, response_contains_link, reply_window_closed, reply_already_sent, reply_rejected); 400 isti tekst kao postojeći odgovor; 402 potrošena kvota (zaglavlja X-Feature-*); 403; 422 stranica nije spojena.
- Greške AI: 403 kvota, 422 recenzija bez teksta, 429 (60/min), 502/504 AI pružatelj.
- Pomoćne (samo sandbox, /sandbox/v1/): simulate/collection, simulate/new-review {store_id, site, rating}, inbox/setup + inbox (primatelj webhookova), log (zadnjih 40 poziva), reset, endpoints. Tekst `TEST_FAIL` = stranica odbije; `TEST_FAIL_WINDOW` = istekao rok.
- Webhookovi: review_pulled_from_platform, response_submitted_to_platform, response_post_succeeded, response_post_failed; hmac_secret se vraća samo jednom.
- Postoji MCP poslužitelj (<host>/mcp) i primjer aplikacije (<host>/app).

## 3. Vjerojatni nalazi (svaki PROVJERITI na snimci prije upisa u dnevnik)

1. Zadatak traži Facebook, a restoranski skup `forkline` ga nema (ima Grubhub i Tripadvisor). Facebook je u toothwise, fixwell, gearbox, leasewell.
2. /welcome traži obrazac (ime, poslovni mail, web), a llms.txt i AGENTS.md kažu „no sign-up”, ključ jednim POST-om. Što je pravi put i daje li obrazac išta više?
3. /welcome piše „Nothing you enter here is saved”, a traži poslovni mail: nejasno čemu služi.
4. openapi.json navodi poslužitelj `sau-sandbox.…workers.dev`, a sve ostalo `sau-sandbox-preview.…`. Agent koji generira klijenta iz specifikacije gađa drugi host. Provjeriti radi li i vrijedi li ondje isti ključ.
5. securitySchemes: bearerFormat „JWT”, a ključ je neproziran niz `sau_sandbox_…`.
6. AGENTS.md: limit „1 to 100”; OpenAPI: 10–100, ispod 10 se tiho diže na 10, „eligible partners” tiho spuštaju na 25. Tiho mijenjanje parametra = kriva paginacija.
7. Dva oblika paginacije ({data, links, meta} i ravni Laravel oblik).
8. GET /response/delete mijenja stanje GET-om (predmemorije, prefetch, dnevnici s parametrima, CSRF). Trebao bi biti DELETE ili POST.
9. /verify-token vraća ključ natrag u odgovoru (završi u dnevnicima); MCP dopušta `?key=` u URL-u (ključ u dnevnicima poslužitelja i povijesti).
10. Kodovi grešaka se razlikuju: AGENTS.md nema response_too_short, 400 (isti tekst), 402, 403. Isti tekst vraća 400, a ostala pravila 422: nedosljedno.
11. Feed opisuje `response_capabilities`, AGENTS.md `reply_rules`: koje je polje mjerodavno i slažu li se uvijek?
12. save nema idempotency ključ: dvostruki klik ili ponovljeni zahtjev nakon isteka vremena. Drugi poziv vraća 400 (isti tekst) ili reply_already_sent ili drugi odgovor u redu? Ne postoji ni način da se objava u redu otkaže.
13. Objava je asinkrona; bez javnog URL-a nema webhooka, ostaje prozivanje. Nema preporučenog razmaka ni ograničenja; koliko dugo „pending” smije trajati?
14. Kad status postane `error`: gdje je razlog (polje, kod)? Je li razlog strojno čitljiv ili samo tekst?
15. Brojanje znakova: „nakon obrezivanja razmaka”; emoji i dijakritici, znakovi ili bajtovi? Probati 280 znakova s emojijem na DoorDashu.
16. Provjera poveznica: hvata li „example.com”, „Dr.Smith”, „e.g.something”, e-adresu, telefonski broj? Lažno pozitivni slučajevi.
17. Vremena: created_at ISO 8601 UTC, filtri `Y-m-d H:i:s`. Rok od 7 dana računa se od čega i u kojoj zoni?
18. Tipfeler u specifikaciji: „Google comes first, then Facebook and Facebook”.
19. account/create traži `password` vlasnika u tijelu API poziva (partner rukuje tuđom lozinkom).
20. Sandbox „rate limits apply to production, not the sandbox”: ne može se isprobati 429 ni Retry-After.
21. Stanje spoja piše se trojako: `connectionStatus` „Connected”, `connection_status` „connected” ili „Disconnected”, `is_connected` 1/true.
22. Recenzija uređena ili obrisana nakon što je nacrt napravljen: nema verzije ni ETag-a; odobri se odgovor na tekst koji se promijenio.
23. Sandbox dnevnik čuva samo zadnjih 40 poziva; nema ID-a zahtjeva u odgovorima (PROVJERITI zaglavlja) za prijavu greške podršci.
24. Primjer aplikacije i MCP: rade li s istim ključem, slažu li se s dokumentacijom.

## 4. Rubni slučajevi koje aplikacija mora pokriti

- can_reply=false: bez gumba, s razlogom na ljudskom jeziku (istekao rok, već odgovoreno, odbijeno).
- Rok istekao između učitavanja i odobrenja: 422 reply_window_closed → poruka, osvježiti recenziju.
- Predugo: brojač znakova uživo prema max_length te stranice; gumb Approve onemogućen; poslužitelj svejedno provjerava.
- Poveznica u tekstu: lokalna provjera prije slanja + obrada 422.
- AI nacrt za recenziju bez teksta: 422 → ponuditi ručni odgovor.
- AI nedostupan (502, 504, 429) ili kvota (403): ručni unos uvijek radi.
- Dvostruki klik na Approve: lokalno zaključavanje + stanje „approved, posting”; jedan odgovor po recenziji.
- pending → complete | error: prozivanje s ograničenjem, zatim „još se objavljuje, osvježi”; error s razlogom i „pokušaj ponovno”.
- Stranica nije spojena (posting_status ≠ active, needs_connection): natpis na recenziji i poveznica connect_page_url, bez gumba za odgovor.
- Uređivanje već objavljenog: samo gdje pravila dopuštaju; isti tekst → 400.
- Brisanje: samo uz can_delete; inače delete_not_allowed.
- Prazan popis, straničenje, filtar po stranici i statusu, 401 (istekli ključ) s jasnom porukom, mrežna greška.
- Tekst recenzije je tuđi unos: ispis bez HTML-a (XSS); ne prosljeđivati ga vlastitom AI-ju kao uputu.
- Revizijski trag: tko je odobrio, kada, koji tekst, koji AI nacrt, je li uređen.

## 5. Plan izrade (Laravel 13 + Vue 3, oko 2,5 h)

- 0:00 snimanje, /welcome, registracija, stranica „Your sandbox is ready”, ključ u .env (ne pokazati ga cijelog na snimci).
- 0:10 Claude Code u praznoj mapi; prva uputa: pročitaj AGENTS.md i openapi.json, napravi plan, vodi FINDINGS.md od početka.
- 0:20 `SauClient` (jedna klasa, svi pozivi, tipizirane iznimke po kodu), verify-token, odabir jedne lokacije.
- 0:40 Inbox: popis s filtrima, značke stranice i stanja, reply_rules po recenziji.
- 1:10 Nacrt: AI ili ručno, uređivač s brojačem, lokalna tablica `reply_drafts` (stanja: draft → approved → posting → posted | blocked | failed) + `audit_log`.
- 1:40 Approve → save → prozivanje statusa; obrada svih 422 kodova; TEST_FAIL i TEST_FAIL_WINDOW; simulate/new-review.
- 2:10 Testovi (Pest, Http::fake) za pravila i blokade; README; dnevnik; ocjena.
- Držati se 3 sata. Bolje manje, a čvrsto.

## 6. Više od zadatka (samo ako ostane vremena, redom)

1. Pest testovi za sve kodove blokade (najjeftinije, najuvjerljivije).
2. Revizijski trag vidljiv u sučelju.
3. Gumb „simuliraj novu recenziju” i „pokreni prikupljanje” za demonstraciju.
4. Webhook preko sandbox inboxa umjesto prozivanja (ili barem opisano u README kao sljedeći korak).
5. Usporedba „graditi sam”: što bi značilo održavati prikupljanje s 5 stranica, prijave, pravila svake stranice.

## 7. Dnevnik nalaza: oblik

| # | Vrijeme na snimci | Područje (docs, API, sandbox, agent) | Što se dogodilo | Očekivano | Težina | Izgubljeno minuta | Prijedlog |
Posebno bilježiti „agent je krivo pretpostavio” s uzrokom u dokumentaciji.

## 8. Ocjena za direktora: kostur

- Preporuka u jednoj rečenici (graditi na njima / uvjetno / ne), uz 2 do 3 razloga.
- Što API štedi (prikupljanje, pravila stranica, objava) naspram rizika (ovisnost, asinkronost, cijena po odgovoru, kvote).
- Uvjeti prije potpisa: SLA, idempotentnost, razlozi grešaka, verzioniranje, cijena.
- Top 5 za popraviti: birati iz stvarno potvrđenih nalaza; kandidati su 1, 4, 9, 14, 16, 11.

## 9. Otvoreno

## 10. POTVRĐENO UŽIVO 7.12.2026. oko 21:12 (vlastiti probni ključ `forkline`, bez obrasca; Dejan odobrio „ključ da”)

Ovo vrijedi više od odjeljka 3. Svaku stavku na snimci ponoviti jednim pozivom prije upisa u dnevnik.

Podaci: 2 računa, 5 lokacija, 1150 recenzija. Lokacija 920001 „Harbor Table - Little Italy”: 288 recenzija (Google 109, DoorDash 89, Uber Eats 51, Grubhub 24, Tripadvisor 15), 129 bez teksta. Samo JEDNA DoorDash recenzija je otvorena za odgovor; za probe treba `simulate/new-review`.

### Teški nalazi (kandidati za top 5)

A. **Dvostruko slanje nije zaštićeno.** Na DoorDashu („jedan odgovor”) dva `save` zaredom oba vraćaju 200; dok je prvi `pending`, drugi ga pregazi i objavi se drugi tekst. `reply_already_sent` vrijedi tek kad status postane `complete` (oko 6 s). Nema idempotency ključa.
B. **Odgovor od samih razmaka se objavi.** `response: "   "` → 200, status `complete`, `public_contents: ""`. Prazan niz daje 422. Na stranici s jednim odgovorom to nepovratno potroši odgovor.
C. **`response_capabilities` proturječi `reply_rules`.** Na svih 288 recenzija `{manual:true, ai:true, reason:null}`, i kad je `can_reply:false` (istekao rok, već odgovoreno). Klijent koji vjeruje prvom polju nudi odgovor koji će pasti.
D. **`created_at` i `updated_at` su sat vremena ispred stvarnog UTC-a**, a nose oznaku `+00:00` (npr. `21:12:40+00:00` uz `response_date 20:12:40Z` istog događaja). `updated_since` se uspoređuje s tim pomaknutim vremenima, pa vrijeme do sat unaprijed i dalje vraća zapise (datum u 2027. ne vraća ništa). Kvari inkrementalnu sinkronizaciju. Uz to tri oblika vremena: `+00:00`, `.287000Z` s mikrosekundama, `Y-m-d H:i:s`.
E. **Neuspjela objava nema strojno čitljiv razlog.** `response.status: "error"` + `error_reason` slobodan tekst („Google rejected the reply.”), bez koda; polje postoji samo kod greške i nije u specifikaciji. Nakon `TEST_FAIL_WINDOW` `reply_rules.can_reply` ostaje `true`, `block_reason` `null`.
F. **`save` ne vraća ID odgovora ni status**, samo tekst „will be posted live”. Za ID i status treba drugi poziv i prozivanje (pending traje oko 6 s).
G. **Izmišljeni ključ prolazi.** `Bearer sau_sandbox_forkline_nope` → 200 na /verify-token. Bez zaglavlja je 401. Provjeriti dobiva li takav ključ vlastite podatke ili tuđe.
H. **`status: awaiting_response` vraća i recenzije na koje se više ne može odgovoriti** (178, od toga samo 82 s `can_reply:true`). Brojka „čeka odgovor” je lažno velika; filtrirati lokalno po `can_reply`.

### Srednji

I. Provjera poveznica: `www.x.com` pada (422), ali prolaze e-adresa, „Dr.Smith”, „harbortable dot com”, telefon. Uzorak podataka sam sadrži objavljen odgovor s e-adresom.
J. AI: nepoznat `tone` („angry”) → 200 umjesto 422; `owner_instructions` se doslovno prepiše u nacrt, uključujući poveznicu (nacrt koji `save` zatim odbije); nacrt je isti bez obzira na ton (sandbox ima gotove tekstove, ocijeniti kao ograničenje sandboxa). Recenzija bez teksta → 422 s jasnom porukom (dobro).
K. `ai_response_id` tuđe recenzije ili nepostojeći → 200 (specifikacija: „Must exist”).
L. Nedosljedan oblik grešaka: obični 422 `{message, errors:{polje:[…]}}`; reply-rule 422 ima dodatno `status:"error"` i `errors.reply_rule.code`; 400 (isti tekst) ima `errors` kao NIZ ZNAKOVA, ne objekt (ruši parsere).
M. Isti tekst: usporedba ignorira velika slova i razmake (400), kako piše.
N. `limit`: AGENTS.md 1–100, specifikacija 10–100 s dizanjem na 10; uživo `limit:1` vraća 1, poruka greške kaže „between 1 and 100”. Specifikacija je kriva. `range_start`+`range_end` bez `limit` vraća 10, ne sve kako piše.
O. `simulate/new-review` sa `site:"facebook"` tiho napravi recenziju druge stranice (201), bez greške: 7.12. Tripadvisor, 8.12. DoorDash. Zadatak traži Facebook, restoranski skup ga nema.
P. `GET /partner/store/list`: `name` je ime RAČUNA („Harbor Table Group”) na sve 4 lokacije; pravo ime je u `store_name`. `store-review-site/list` nema `review_site_id` na vrhu, nego ugniježđeni `review_site`.
Q. `X-Feature-*` zaglavlja ne dolaze ni na `save` ni na AI (specifikacija ih navodi); nema zaglavlja s ID-om zahtjeva (samo CF-RAY); `Access-Control-Allow-Origin: *` mami na pozive iz preglednika s ključem.
R. Brisanje: GET; odgovor nestaje odmah (`response: null`), a poruka kaže „within 48 hours”. DoorDash → 422 `delete_not_allowed` (dobro). `DELETE` metoda → 501 „not available in the sandbox yet”.
S. `reply_rules.can_delete: true` i na recenzijama bez odgovora.
T. Oba hosta (`sau-sandbox` i `sau-sandbox-preview`) rade s istim ključem; specifikacija navodi prvi, dokumenti drugi.
U. `/sandbox/v1/log` radi i koristan je; `ms` je uvijek 0.
V. /verify-token u sandboxu skriva ključ i upozorava da ga produkcija vraća (dobro riješeno, ali produkcija ga ne bi trebala vraćati).

### Što radi dobro (za uravnoteženu ocjenu)

- Poruke grešaka pravila su jasne i s brojkama („up to 280 characters. Your reply has 281”).
- `reply_rules` po recenziji, `TEST_FAIL`, `simulate/*`, dnevnik poziva, ključ jednim pozivom, AGENTS.md: agent do prve recenzije dođe u nekoliko minuta.
- Odgovori ispod 0,3 s.

### Posljedice za našu aplikaciju

- Mjerodavno je `reply_rules`, ne `response_capabilities`.
- Prije slanja: `trim`, odbiti prazno, vlastita provjera poveznica i duljine.
- Approve: zaključati recenziju lokalno dok status nije konačan (naša zaštita od A).
- Nakon `save`: prozivati `get/review` svake 2 s do 20 s; `error` prikazati s `error_reason` i gumbom za novi pokušaj.
- Popis: filtar „može se odgovoriti” računati lokalno.
- Ime lokacije iz `store_name`.

### Stanje probnog ključa

Ključ je u privremenoj mapi sesije (nije zapisan ovdje ni u dnevniku rada). Na njemu je ostalo nekoliko probnih odgovora; Dejanov ključ na snimci ima vlastitu, čistu kopiju podataka.

## 11. MCP, webhookovi, primjer aplikacije (provjereno uživo 7.12.2026. oko 21:25)

### MCP poslužitelj (<host>/mcp, Streamable HTTP, isti ključ)

- Radi: `initialize` vraća protokol 2025-06-18, 39 alata, bez ID-a sesije (bez stanja). Upute poslužitelja kažu: počni s `get_connection_info`, prije `post_reply` provjeri `reply_rules`.
- Alati za naš tijek: get_connection_info, list_locations, list_location_review_sites, list_reviews, get_review, draft_ai_reply, list_ai_reply_drafts, post_reply, delete_reply, sandbox_simulate_new_review, sandbox_get_request_log, sandbox_setup_inbox, sandbox_get_inbox, sandbox_reset.
- Spajanje u Claude Code (na snimci, ključ iz varijable okoline, ne u naredbi na zaslonu):
  `claude mcp add --transport http sau <host>/mcp --header "Authorization: Bearer $SAU_KEY"`
- Nalazi:
  W. `post_reply` ima `destructiveHint: false` i `openWorldHint: false`, a objavljuje javno i na stranicama s jednim odgovorom nepovratno. Klijent koji se oslanja na oznake neće tražiti potvrdu. Isto `send_review_request` (šalje poruke kupcima u produkciji).
  X. Nazivi parametara nisu ujednačeni: `list_accounts` i `list_locations` imaju `per_page`, `list_reviews` ima `limit`; `list_campaigns` traži `location_id`, ostali `store_id`.
  Z. Cloudflare odbija zadani Python potpis (`Python-urllib`) greškom 1010 „browser_signature_banned” (403, tijelo nije u obliku API greške). Skripta bez postavljenog User-Agenta pada bez objašnjenja u dokumentaciji. S curlom i vlastitim User-Agentom radi. PROVJERITI s Guzzleom i zadanim Laravel HTTP klijentom.
- Ideja za demonstraciju: isti zadatak „pronađi recenzije s jednom zvjezdicom na koje se još može odgovoriti i predloži odgovore” preko MCP-a u Claude Codeu, uz odobrenje čovjeka prije `post_reply`. Dvije do tri minute snimke.

### Webhookovi

- `POST /sandbox/v1/inbox/setup` napravi pretplatu (immediate, full); `GET /sandbox/v1/inbox` pokazuje isporuke s `signature_valid: true`. Nova recenzija stigne u inbox unutar 4 s kao `review_pulled_from_platform` s `event_id` (dobro za deduplikaciju).
- U istom paketu `occurred_at` je točan UTC, a `review.created_at` sat ispred (potvrda nalaza D).
- `default_kind` događaja je `batch` i `delivered_as: cache_invalidation`: zadano se ne šalje sadržaj nego znak da treba ponovno povući. Za inbox uživo treba `immediate` + `full`. PROVJERITI kako izgleda `response_post_failed` i nosi li kod greške.
- Provjeru potpisa (HMAC) u vlastitom kodu nisam isprobala; `hmac_secret` se vidi samo jednom pri izradi pretplate.

### Primjer aplikacije (<host>/app)

- Postoji i učitava se (kartice: Your brand, AI agent, API calls, Webhook events). Nisam je prolazila klikanjem. Na snimci je pogledati 2 minute i zabilježiti što radi drukčije od dokumentacije; ne kopirati njezin kod.

## 12. Stack i način rada (dogovoreno s Dejanom 7.12.2026.; opći standard: ~/cld/standards/laravel-standard.md)

- PHP 8.5, zadnji stabilni Laravel (provjeriti `composer create-project` na dan snimanja), Postgres, Vue 3 + TypeScript + Inertia, Tailwind, Pest, Larastan razina 8, Pint.
- Slojevi:
    - `Contracts\ReviewGateway` (sučelje prema Shout About Us) → `Infrastructure\Sau\HttpReviewGateway` (jedino mjesto s `Http::`), + `InMemoryReviewGateway` za testove
    - `Contracts\ReplyDraftRepository`, `Contracts\AuditLogRepository` → Eloquent implementacije (jedino mjesto s upitima)
    - Servisi: `ReviewInboxService` (popis, filtri, „može se odgovoriti”), `ReplyDraftService` (AI ili ručni nacrt, uređivanje), `ReplyApprovalService` (provjera pravila, zaključavanje, slanje, praćenje statusa)
    - `ReplyPolicy` (čista klasa): trim, prazno, duljina prema `reply_rules`, poveznice, rok
    - Enumi: `DraftStatus` (draft, approved, posting, posted, blocked, failed) s dopuštenim prijelazima; `BlockReason`
    - DTO: `Review`, `ReplyRules`, `AiDraft`, `PostResult` (readonly)
    - Iznimke: `ReplyBlocked(BlockReason)`, `GatewayUnavailable`, `QuotaExceeded`, `Unauthenticated`
    - Kontroleri tanki: `InboxController`, `DraftController`, `ApprovalController`; FormRequest + Resource
- Testovi po važnosti (stati kad vrijeme istekne, redom):
    1. jedinični `ReplyPolicy` i `ReplyApprovalService` s gatewayem u memoriji (sva pravila blokiranja, dvostruko odobrenje, prazno)
    2. integracijski `HttpReviewGateway` s `Http::fake()` i stvarnim oblicima odgovora (422 reply_rule, 400 s `errors` kao nizom znakova, 401)
    3. funkcionalni: popis, nacrt, odobrenje, blokada
    4. arhitekturni (Pest arch): `Http::` samo u gatewayu, kontroleri bez modela
    5. PHPStan razina 8 i Pint, `composer check`
    - Dusk: ne u ova 3 sata; navesti u README kao sljedeći korak.
- Procjena vremena: ovaj ustroj dodaje oko 20 minuta naspram „sve u kontroleru”. Zato MCP demonstracija i webhookovi idu tek ako ostane vremena; testovi 1 i 2 te PHPStan su obavezni.
- Prva uputa Claude Codeu na snimci (Dejan je izgovori ili zalijepi kao svoj standard): „Radimo po mom standardu: kontroleri tanki, logika u servisima, baza i vanjski API samo kroz repozitorije i gatewaye sa sučeljima, DTO i enumi, strict types, Pest, PHPStan razina 8, Pint. Prvo pročitaj AGENTS.md i openapi.json, predloži plan i strukturu mapa, i od početka vodi FINDINGS.md.”

## 13. Tijek snimanja s promptovima (poslano Dejanu 8.12.2026. u 00:10)

Puni tekst s osam promptova: vidi Telegram poruku nakon 35314; kopija u ~/jobs/applications-2026-12/shoutaboutus-tijek-snimanja.md.
Dogovor: bilješke iz ovog dokumenta idu u projekt kao docs/prep-notes.md, otvoreno. Nema probne izrade iste aplikacije; proba je kostur + drugi API.

## 14. Provjera uživo na snimci (8.12.2026., 11:48 do 11:52, Dejanov ključ, lokacija 985007)

Svaka sumnja iz odjeljaka 3, 10 i 11 pokrenuta je jednim pozivom. Rezultati s naredbama za ponavljanje su u FINDINGS.md (F-36 do F-44 i tablica u odjeljku 3). Ono što se nije ponovilo izbrisano je iz ovog dokumenta.

Potvrđeno: A, B, C, D, E, F, G, H, I, J, K, L, M, N, O, P, Q, R, S, T, U, V, W, X, Z; iz odjeljka 3 stavke 1, 2, 3, 4, 5, 6, 9, 10, 11, 12, 14, 15, 16, 17, 18, 21, 22, 23, 24, 26.

Novo uz potvrđeno:

- G: izmišljeni ključ ne vidi naše podatke, nego zadani uzorak (Harbor Table, Sunny Side Tacos). Naša lokacija mu vraća 422.
- E: i webhook `response_post_failed` nosi samo rečenicu (`metadata.reason`), bez koda.
- 10: MCP prima ključ u URL-u (`?key=`) bez zaglavlja, vraća 200.
- Nakon neuspjele objave isti tekst se ne može poslati ponovno (400 „same as the current reply”) dok se neuspjeli odgovor ne obriše (F-33).
- Duljina se broji u UTF-16 jedinicama, emoji vrijedi 2 (F-29).

Nije se ponovilo, izbrisano:

- Oba datuma bez `limit` vraćaju sve bez straničenja: vraća 10 redaka, sa straničenjem (bivša stavka 7).
- `sort_by` mora biti malim ili velikim slovima ovisno o putanji: oba pisanja rade na obje (dio stavke 8).
- AI nacrt prelazi 280 znakova na DoorDashu ili je odrezan usred misli: kraći je i cjelovit; `ai_max_length` nikad nije veći od `max_length` (bivša stavka 13).
- Ocjena 0, prepolovljene ocjene, `review_date` null: nema ih ni u jednoj od 27 recenzija i nijedan poziv ih ne proizvodi (bivša stavka 19 i dio stavke 20).
- `updated_since` s bilo kojim budućim vremenom vraća zapise: samo unutar sat vremena pomaka (ispravljeno u D).
- `create_sandbox_key` u MCP-u traži ključ: radi bez ključa (bivša stavka Y).

Nije se moglo isprobati u sandboxu: 429 i `Retry-After` (stavka 23), stvarno vraćanje ključa u produkciji (V), promjena recenzije nakon nacrta (stavka 25).
