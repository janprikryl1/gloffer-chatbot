# Analýza DB `bakalarka` (produktový katalog) a návrh napojení na AI

*Stav k 8. 12. 2026. Analýza proběhla jen čtecími dotazy (`SELECT`, `SHOW`, `information_schema`) v transakci `READ ONLY`. Do databáze se nic nezapisovalo.*

Server: školní krypto DB server (MySQL **8.0.46**, port 3307), databáze `bakalarka`.

---

## 1. Shrnutí v pěti bodech

1. **Jádro katalogu je vyscrapovaná Heureka**: 2,18 mil. produktů (`Product`) s kategoriemi, parametry (`Property` → `PropertyValue` → `ProductPropertyValue`) a obrázky. Scraping proběhl 28. 3. – 23. 4. 2026 a **je hotový asi z třetiny** (2,17 mil. URL hotových, 4,0 mil. čeká).
2. **Katalog je silně nevyvážený**: ~1,0 mil. produktů je *bydlení* a ~0,95 mil. *knihy/filmy/hudba*. Elektronika má jen 14,7 tis. položek. Přitom obě testovací poptávky v aplikaci jsou na telefony (iPhone 15, Galaxy S25), které v katalogu prakticky nejsou.
3. **V hlavních tabulkách chybí ceny a popisy**: `Product.Description` je vyplněný u 301 produktů, EAN u 4. Ceny e-shopů jsou jen v surovém JSONu staršího scrapu (`rawJsonProducts`, říjen 2025), který **není napojený** na `Product`. `ProductOffer` má 297 řádků z testovacích obchodů.
4. **Parametry jsou použitelné, ale „špinavé“**: 39 % produktů nemá žádný parametr. Hodnoty jsou text s jednotkou („80 cm“, „500 g“ vedle „1 kg“) a stejné vlastnosti mají různé názvy (*Hmotnost* / *Váha*, *Rozměr* / *Rozměry*). Pro porovnávání je bude potřeba normalizovat.
5. **Na AI bych šel stejně jako u chatbota Serious Broker**: Claude Messages API s nástroji (tool use), které spouští vlastní backend. Doplnil bych fulltextové (později i sémantické) hledání produktů. MCP server dává smysl jako **doplněk** nad stejnými nástroji (pro vývoj nebo pro uživatele s vlastním Claude), ne jako hlavní cesta pro web. Podrobně v kapitole 6.

---

## 2. Co v databázi je

30 tabulek, které se dají rozdělit do čtyř skupin.

### 2.1 Produktový katalog (to, co chceme dostat do AI)

| Tabulka | Řádků (přibližně) | Velikost | K čemu |
|---|---:|---:|---|
| `Product` | 2 175 989 | 501 MB | produkt: `Name`, `Description`, `Ean`, `HeurekaUrl`, `HeurekaCategoryPath`, `scraped_at` |
| `Category` | 240 | – | vlastní strom kategorií, jméno je celá cesta („Elektronika > Baterie a nabíjení > Powerbanky“) |
| `ProductCategory` | 6,4 mil. | 202 MB | M:N produkt–kategorie. Produkt je zařazen do **všech úrovní** cesty (typicky 3 řádky) |
| `Property` | 2 140 | – | název parametru, **vázaný na kategorii** (`CategoryId`, unikátní `CategoryId + Name`) |
| `PropertyValue` | 581 tis. | 27 MB | hodnota parametru (text, unikátní `PropertyId + Value`) |
| `ProductPropertyValue` | 5,5 mil. | 174 MB | M:N produkt–hodnota parametru |
| `ProductImage` | 3,4 mil. | 370 MB | URL obrázků (CDN Heureky), `is_local`, `LocalPath` |
| `ProductOffer` | 297 | – | nabídky **registrovaných** obchodů (`Comparyo_Shops`): cena, dostupnost, doprava |

```
Category 1───N Property 1───N PropertyValue
   │                               │
   N                               N
ProductCategory N───1 Product 1───N ProductPropertyValue
                        │  │
                        │  └──N ProductImage
                        └─────N ProductOffer N───1 Comparyo_Shops
```

### 2.2 Scraping (pracovní tabulky)

| Tabulka | Řádků | Poznámka |
|---|---:|---|
| `product_urls` | ~6,2 mil. | fronta URL: `completed` 2 174 512, `pending` 4 002 281, `failed` 9 708, `scrapping` 7 |
| `product_urls_old` | 14,2 mil. | starší fronta (945 MB), vazba na `categories_urls` |
| `categories_urls` | 3 727 | URL kategorií Heureky |
| `rawJsonProducts` | 1,09 mil. | **surový JSON** staršího scrapu (říjen 2025, **4,8 GB**). 820 tis. neprázdných. Klíč `product_id` = `product_urls_old.id`, **ne** `Product.Id` |
| `shops` | 72 tis. | vyscrapované e-shopy z Heureky (název, URL, telefon) |
| `shops_contacts` | 82 tis. | e-maily a telefony e-shopů (**osobní/kontaktní údaje**) |

Struktura JSONu v `rawJsonProducts` (ukázka, zkráceno):

```json
{
  "Id": 5848598,
  "Name": "KNIPEX Nůž na kabely s háčkem, 1620165SB",
  "Categories": ["Dílna, stavba, zahrada", "Nářadí pro dílnu a zahradu", "...", "Pracovní nože"],
  "Parameters": {"Výrobce": "Knipex"},
  "Description": "<p>K odstraňování plášťů...</p><ul><li>Délka: 165 mm</li><li>Hmotnost: 85 g</li></ul>",
  "Images": ["https://img-cdn.heureka.group/v1/...jpg"],
  "Offers": [{"ShopName": "Prumix", "Price": "530 Kč", "Delivery": "65 Kč",
              "Availability": "Do týdne • 1 varianta", "Reviews": "93 % • 86 recenzí", "ShopUrl": "/exit-click-web?..."}]
}
```

V JSONu jsou tedy **ceny, obchody, recenze obchodů a HTML popisy**, které v normalizovaných tabulkách chybí. Ve vzorku 10 000 záznamů mělo nabídky 65 %.

### 2.3 Aplikace „Comparyo“ (uživatelé, obchody, poptávky)

| Tabulka | Řádků | Poznámka |
|---|---:|---|
| `Comparyo_Users`, `Comparyo_Roles`, `Comparyo_UserRoles` | 5 / 0 / 2 | uživatelé (heslo jako hash), role |
| `Comparyo_Shops`, `ShopLocations`, `ShopUserAccess` | 7 / 8 / 0 | registrované obchody, `Feed_url` (XML feed Heureka formátu), `Status` (`active`, `rejected`) |
| `Inquiry`, `InquiryTargetShop`, `InquiryResponse` | 2 / 0 / 0 | **poptávky** uživatele („hledám Samsung Galaxy S25 256GB, černý, stav A/A+...“), na které odpovídají obchody cenou |
| `Notification`, `Comparyo_AuditLogs` | 45 / 42 | notifikace, audit adminů |

Jsou to testovací data, ale vypadá to, že aplikace má kromě srovnávače i **„obrácenou aukci“**: uživatel napíše poptávku a obchody nabízejí.

### 2.4 Zálohy a procedury

- Zálohy z 13. 4. 2026: `Category_backup_*`, `ProductCategory_backup_*`, `Property_backup_*`, `PropertyValue_backup_*`, `ProductPropertyValue_backup_*` (~370 MB).
- Procedury: `parse_all_raw_json_products`, `parse_interval_raw_json_product` volají `parse_raw_json_product`, **která v DB neexistuje**. Dál `clear_all_data_CAUTION` (nespouštět).
- Pohledy (views) ani FULLTEXT indexy nejsou. `Product.Name` má jen B-tree index, takže hledání `LIKE '%iphone%'` projde 2 mil. řádků.

---

## 3. Objem a kvalita dat

### 3.1 Pokrytí polí v `Product`

| Pole | Vyplněno | % |
|---|---:|---:|
| `Name` | 2 175 989 | 100 % |
| `HeurekaCategoryPath` | 2 175 989 | 100 % |
| obrázek (`ProductImage`) | 2 143 013 | 98 % |
| aspoň 1 parametr | 1 326 182 | 61 % |
| `Description` | 301 | 0,01 % |
| `Ean` | 4 | 0,0002 % |
| cena / nabídka | 0 (Heureka), 297 (vlastní obchody) | ~0 % |

Obrázky jsou jen jako URL na CDN Heureky. Lokálně stažených je 1 142 (`is_local = 1`).

### 3.2 Počet parametrů na produkt

| Parametrů | Produktů |
|---:|---:|
| 0 | 849 807 |
| 1 | 369 989 |
| 2 | 219 202 |
| 3–5 | 395 086 |
| 6–10 | 247 791 |
| 11–14 | 72 985 |
| 15 a více | 21 129 |

### 3.3 Rozložení podle kategorií (horní úroveň vlastního stromu)

| Kategorie | Zařazení |
|---|---:|
| Bydlení a nábytek | 1 008 210 |
| Knihy, filmy a hudba | 947 908 |
| Potraviny a nápoje | 85 223 |
| Móda a doplňky | 37 562 |
| Dětské zboží | 23 908 |
| Erotika | 21 918 |
| Domácnost a drogerie | 17 500 |
| Auto-moto | 15 272 |
| Elektronika | 14 662 |
| Zverimex | 3 493 |
| Nezařazeno | 303 |
| ostatní (Hobby, Kancelář, Sport, …) | < 20 |

### 3.4 Nejčastější parametry

| Parametr | Použití | Různých hodnot |
|---|---:|---:|
| Autor | 423 245 | 198 619 |
| Jazyk | 404 778 | 152 |
| Barva | 384 469 | 3 425 |
| Počet stran | 378 084 | 4 438 |
| Vazba | 372 471 | 621 |
| Rok vydání | 301 516 | 244 |
| Materiál | 289 454 | 3 799 |
| Nakladatelství | 218 241 | 12 183 |
| ISBN | 184 145 | 182 973 |
| Váha | 174 383 | 4 790 |
| Objem | 92 793 | 2 952 |
| Hmotnost | 91 912 | 10 429 |
| Rozměry / Rozměr | 53 067 / 35 313 | 2 211 / 868 |

### 3.5 Zjištěné problémy

| # | Problém | Dopad na AI porovnávání |
|---|---|---|
| P1 | **Dvě různé taxonomie**: vlastní `Category` (240, „Bydlení a nábytek“) vs. `HeurekaCategoryPath` (510 cest, „Bydlení a doplňky“). Mapování je hrubé: akvarijní kryt je zařazen do „Akvária a skříňky“ | AI musí vědět, kterou taxonomii brát. Filtry podle kategorie budou nepřesné |
| P2 | **Parametry jsou per kategorie**: 2 140 záznamů `Property`, ale jen 1 273 různých názvů (*Barva* existuje v mnoha kategoriích jako různé řádky). 111 z 240 kategorií nemá žádný parametr | Porovnání napříč kategoriemi musí párovat podle názvu, ne podle ID |
| P3 | **Hodnoty jsou text s jednotkou**: „80 cm“, „500 g“ i „1 kg“, „4.5 kg“. Synonyma *Hmotnost*/*Váha*, *Rozměr*/*Rozměry* | Bez normalizace nejde „lehčí než 2 kg“ ani řazení podle čísla |
| P4 | **Chybí ceny, obchody a popisy** v normalizovaných tabulkách. Jsou jen v `rawJsonProducts` ze staršího scrapu a s jiným klíčem | „Kde je to nejlevnější“ dnes nejde zodpovědět |
| P5 | Scraping je **nedokončený** a nevyvážený (4 mil. URL čeká, elektronika skoro chybí) | Dotazy mimo bydlení a knihy vrátí málo nebo nic |
| P6 | Chybí FULLTEXT index nad `Product.Name` | Vyhledávání bude pomalé, bez indexu ho pro chat nejde použít |
| P7 | `ProductOffer.Price` je `varchar`, ceny v JSONu jsou „530 Kč“ | Před řazením převést na číslo |
| P8 | Chybí procedura `parse_raw_json_product` | Parsování JSONu do tabulek nejde z DB zopakovat |
| P9 | Uživatel `crypto`, přes kterého se DB čte, má **plná práva** (DROP, SHUTDOWN, SUPER…). DB sdílí server s krypto daty | AI vrstva musí mít vlastního uživatele jen se `SELECT` na potřebné tabulky |
| P10 | `shops_contacts` (82 tis. e-mailů/telefonů) a `Comparyo_Users` jsou osobní údaje | Nesmí se dostat do nástrojů ani promptu (GDPR) |

---

## 4. Co by AI mělo umět (odhad z „Heureka nové generace“)

Zadání je stručné, takže tohle je můj výklad. Vedoucí by ho měl potvrdit (otázky v kapitole 8).

| Scénář | Příklad dotazu | Co z DB potřebuje | Jde s dnešními daty? |
|---|---|---|---|
| Hledání v přirozeném jazyce | „Hledám zatemňovací závěs 300 cm, béžový“ | název, kategorie, parametry | **ano** (bydlení, knihy) |
| Filtrování podle parametrů | „Akvarijní kryt s LED do 60 cm“ | normalizované číselné parametry | částečně (P3) |
| Porovnání 2–5 produktů | „Porovnej tyhle tři polštáře“ | parametry vedle sebe | ano, kde parametry jsou |
| Doporučení / rozhodnutí | „Co je lepší pro alergika?“ | parametry + popis + recenze | slabě (chybí popisy, recenze) |
| Nejlepší cena / obchod | „Kde to koupím nejlevněji?“ | nabídky, ceny, doprava, hodnocení obchodu | **ne** (P4) |
| Pomoc s poptávkou | „Napiš poptávku na Galaxy S25 a pošli vhodným obchodům“ | `Inquiry`, obchody | technicky ano, dat málo |

---

## 5. Jak je řešený chatbot v Serious Broker (C:\Users\jan.prikryl\Desktop\bakalarka_backend_adela a C:\Users\jan.prikryl\Desktop\Frontend_bakalarka)

Podrobně v `bakalarka_backend_adela/docs/ai-chat.md`. Shrnutí:

- **Architektura**: React widget → `POST ai_chat/chat.php` (PHP 8.0) → **Claude Messages API s tool use** → odpověď přes SSE (streaming) zpět do widgetu.
- **MCP se nepoužívá.** Nástroje jsou PHP třídy (`ai_chat/src/Tools/...`) s `name()`, `description()`, `inputSchema()` a `execute()`. Registrují se v `ChatFactory::tools()`. Backend je spouští ve smyčce, dokud model vrací `stop_reason = tool_use` (max. `AI_CHAT_MAX_TOOL_ROUNDS`, výchozí 3).
- **SQL je v repozitářích** (`ai_chat/src/Data/`) a sdílí se s REST endpointy webu, takže chat a web vrací stejná čísla.
- **Bezpečnost v kódu**: ID uživatele jen z tokenu, `InputValidator` odmítne neznámé parametry, výsledky jsou explicitní výčet polí, zápisy jen do snadno vratných dat uživatele, formuláře se jen předvyplní („draft“).
- **Kontext**: system prompt + mapa webu + obsah veřejných stránek s prompt cachingem. Články a slovník se nečtou z indexu, ale nástrojem živě z DB.
- **Provoz**: model `claude-haiku-5-5`, rate limit na IP/uživatele, uložení konverzací, administrace (model, limity, náklady, historie), PHPUnit testy s fake klientem.
- Raw HTTP místo SDK kvůli PHP 8.0 na hostingu.

---

## 6. Varianty pro produktový katalog

### A) Stejný vzor jako Serious Broker: backend + Claude tool use *(doporučuji jako základ)*

Model dostane malou sadu nástrojů nad katalogem a sám si řekne, co potřebuje:

| Nástroj | Vstup | Výstup |
|---|---|---|
| `search_products` | `query`, volitelně `category`, `filters` (parametr → hodnota/rozsah), `limit` ≤ 20 | id, název, kategorie, 3–5 klíčových parametrů, obrázek, (cena od) |
| `get_product` | `product_id` | všechny parametry, obrázky, popis, nabídky |
| `compare_products` | 2–5 `product_id` | tabulka parametrů vedle sebe, sjednocené jednotky, rozdíly |
| `list_categories` | `parent` / `query` | podstrom kategorií + počet produktů |
| `get_category_filters` | `category` | jaké parametry v kategorii existují a jejich hodnoty / rozsahy (aby model věděl, podle čeho filtrovat) |
| `get_offers` *(až budou ceny)* | `product_id` | obchody, cena, doprava, dostupnost, hodnocení |
| `draft_inquiry` *(volitelně)* | text poptávky | předvyplněná poptávka, kterou uživatel sám odešle (stejně jako `draft_*` v SB) |

**Proč**: vzor už máme vyzkoušený (validace, testy, streaming, náklady, administrace). Model nikdy nevidí SQL ani celou DB, jen výsledky nástrojů. 2 mil. produktů se do promptu nikdy nevejde, takže nástroje jsou nutnost, ne volba.

**Co je potřeba navíc oproti SB**: dobré vyhledávání. Model sám neumí najít „zatemňovací závěs“ mezi 2 mil. názvy, to musí udělat `search_products`.

### B) MCP server

MCP je standardní protokol, kterým **klient** (Claude Desktop, Claude Code, IDE, jiný agent) připojí cizí nástroje. Nástroje by byly stejné jako v A, jen vystavené přes MCP.

| Pro | Proti |
|---|---|
| Kdokoli s Claude Desktop / jiným MCP klientem si katalog „připojí“ | Pro **web** srovnávače nic nepřináší: web stejně potřebuje vlastní backend, který volá API |
| Dobré pro vývoj, testování a ladění promptů | Další služba na provoz (proces, autentizace, transport) |
| Hodí se, pokud cílem práce je „katalog jako služba pro AI agenty“ | Rate limit, náklady a GDPR je stejně nutné řešit v backendu |

**Doporučení**: MCP jen jako **tenká vrstva nad stejnými nástroji** (stejné repozitáře / SQL), pokud o to vedoucí stojí, nebo pokud chce práce ukázat i „agentní“ přístup. Messages API umí MCP server připojit i přímo (MCP connector), takže jedna implementace nástrojů může sloužit oběma cestám.

### C) RAG / sémantické vyhledávání (embeddingy)

Ke každému produktu se spočítá vektor (název + kategorie + parametry) a hledá se podle podobnosti významu („něco na zatemnění ložnice“ najde závěsy, i když slovo „zatemnění“ v názvu není).

- Nejde o samostatnou architekturu, ale o **implementaci `search_products`** ve variantě A.
- MySQL 8.0 na serveru **nemá vektorový typ** (ten je až v 9.x). Vektory by musely být jinde (pgvector, Qdrant, nebo upgrade MySQL).
- Anthropic embedding model nenabízí: potřeba třeba Voyage AI nebo lokální vícejazyčný model (např. e5/bge) kvůli češtině.
- 2,2 mil. produktů je jednorázový výpočet a stovky MB vektorů. Je to proveditelné, ale jako **druhý krok**.

**Doporučení**: v první verzi nic navíc. Nástroj `search_products` hledá v názvu produktu přímo v MySQL a vždy omezí hledání na kategorii, kterou model nejdřív vybere přes `list_categories`. Bez kategorie by dotaz procházel 2 mil. řádků. Rychlejší hledání (FULLTEXT index, embeddingy) je úprava DB, tedy práce studentů, kteří řeší data.

### D) Text-to-SQL (model píše SQL sám)

Model dostane schéma a píše `SELECT` dotazy.

- **Nedoporučuji** pro veřejný web: bezpečnost (i read-only uživatel může spustit dotaz, který server zahltí, a to na sdíleném krypto serveru), nepředvídatelné výsledky a schéma EAV (`Property`/`PropertyValue`) je pro model těžké.
- Může se hodit jako **interní** nástroj pro analytiku, ne pro zákazníky.

### Shrnutí doporučení

```
[web / widget] ──► [backend: chat endpoint]
                        │  Claude Messages API + tool use (jako SB)
                        ▼
                 [nástroje: search / get / compare / filters / offers]
                        │
          ┌─────────────┼───────────────────────┐
          ▼             ▼                       ▼
   [MySQL katalog]  (případný vyhledávací   (volitelně MCP server
   read-only user    index řeší jiní)        nad stejnými nástroji)
```

---

## 7. Data řeší jiní studenti

Zdroje dat a úpravy DB nejsou součástí úkolu chatbota. Chatbot bude pracovat s tím, co v DB je. Kde data chybí (ceny, popisy, část kategorií), řekne to uživateli a nebude nic domýšlet. Až data přibudou, stačí upravit nástroje.

---

## 8. Otázky pro vedoucího

Chatbot bude používat zákazník.

1. Co má chatbot hlavně umět: najít produkt, porovnat vybrané produkty, nebo doporučit, který koupit?
2. Má chatbot pomáhat i s poptávkami (sepsat poptávku pro obchody)?
3. Kam se chatbot zapojí: do webu Comparyo, nebo vznikne samostatně? Ve kterém repozitáři a jazyce (PHP jako Serious Broker, nebo jinak)?
4. Stačí chatbot na webu, nebo je potřeba i MCP server, aby katalog uměli používat jiní AI agenti?
5. Jaký je rozpočet na Claude API a kolik uživatelů se čeká?
6. Smím pro chatbota dostat vlastního DB uživatele jen pro čtení? Dnešní uživatel `crypto` má plná práva.

---

## Příloha: použité dotazy (všechny jen čtecí)

```sql
-- přehled tabulek
SELECT table_name, table_rows, data_length FROM information_schema.tables WHERE table_schema='bakalarka';
-- pokrytí polí
SELECT COUNT(*), SUM(Description<>''), SUM(Ean IS NOT NULL) FROM Product;
-- parametry na produkt
SELECT LEAST(n,15), COUNT(*) FROM (SELECT p.Id, COUNT(ppv.PropertyValueId) n
  FROM Product p LEFT JOIN ProductPropertyValue ppv ON ppv.ProductId=p.Id GROUP BY p.Id) t GROUP BY LEAST(n,15);
-- nejčastější parametry
SELECT p.Name, COUNT(*), COUNT(DISTINCT pv.Id) FROM ProductPropertyValue ppv
  JOIN PropertyValue pv ON pv.Id=ppv.PropertyValueId JOIN Property p ON p.Id=pv.PropertyId
  GROUP BY p.Name ORDER BY 2 DESC LIMIT 30;
-- stav scrapingu
SELECT status, COUNT(*) FROM product_urls GROUP BY status;
```
