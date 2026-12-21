# SuperElf API

## Enquête

Enquêtes en antwoorden worden in de database opgeslagen. Kopieer en bewerk
het [enquêtevoorbeeld](surveys/survey-2026-12-19.json), inclusief de datums,
of maak een eigen JSON-bestand zonder id, bijvoorbeeld:

```json
{
  "title": "Korte enquête",
  "intro": "We horen graag wat je van SuperElf vindt.",
  "start": "2026-12-01T00:00:00+01:00",
  "end": "2027-01-01T00:00:00+01:00",
  "questions": [
    { "type": "yesno", "text": "Ik vind de competitie leuk." },
    { "type": "choice", "text": "Wat gebruik je het meest?", "options": ["Competitie", "Beker", "Chat"] },
    { "type": "open", "text": "Wat kan beter?" }
  ]
}
```

Bewaar het bestand als `surveys/survey-YYYY-MM-DD.json` en importeer het met:

```sh
php bin/console.php app:survey-import
```

Zonder `--date` gebruikt het commando de huidige datum in Nederlandse tijd
(`Europe/Amsterdam`). Kies een andere bestandsdatum met bijvoorbeeld
`--date=2026-12-19`. De datum in de bestandsnaam bepaalt alleen welk bestand
wordt gelezen; `start` en `end` in de JSON bepalen de enquêteperiode.

Alleen een bestand opslaan of wijzigen activeert geen enquête; importeer het
om de enquête in de database op te slaan.

Het commando toont de toegekende enquête-id. Wijzigen kan uitsluitend vóór
zowel de oorspronkelijke als de nieuwe starttijd:

```sh
php bin/console.php app:survey-import --date=2026-12-19 --id=123
```

Enquêteperiodes mogen niet overlappen, ook niet bij import of wijziging. Voer
imports en wijzigingen niet gelijktijdig uit: de controle gebruikt geen lock.
Het begin is inclusief en het einde exclusief; een enquête kan dus precies beginnen
wanneer de vorige eindigt. Er zijn één tot vijf verplichte vragen toegestaan,
maximaal één open vraag van 200 tekens. Een `yesno`-vraag biedt Eens,
Oneens en Geen mening. Een keuzevraag heeft twee of drie unieke eigen opties;
Geen mening wordt automatisch toegevoegd, dus maximaal vier in totaal. Zet
Geen mening niet zelf in de opties. De optionele
`intro` is een tekst van maximaal 500 tekens en wordt boven de vragen getoond.
Datums bevatten tijd
en tijdzone: `Z` is UTC, `+01:00` is bijvoorbeeld Nederlandse wintertijd en
`+02:00` zomertijd. Vul de gewenste periode expliciet in; de applicatie gebruikt
niet automatisch de huidige datum.

Een ingelogde gebruiker kan een enquête eenmaal invullen. Antwoorden zijn aan
de gebruiker gekoppeld, niet aan een pool; de database voorkomt dubbele
inzendingen, ook vanaf een ander apparaat of bij gelijktijdige verzoeken.
Bijvoorbeeld: iemand in pool A en B vult maar één keer in en telt één keer mee.
De deelnamestatus en melding werken ook op andere apparaten. Bij het verwijderen
van een gebruiker worden diens antwoorden verwijderd en veranderen de totalen.

Na het invullen ziet de deelnemer de actuele totalen van alle pools samen voor
de gesloten vragen. Open antwoorden worden nooit in de uitslag aan deelnemers
getoond. Alleen gebruikers die hebben ingevuld mogen de totalen opvragen. De
meest recent begonnen enquête blijft zichtbaar tot een volgende enquête begint;
historische enquêtes en antwoorden blijven beschikbaar via het beheercommando.
Tijdens de enquêteperiode staat in het competitiescherm links van de chatknop
een enquêteknop die naar een apart scherm leidt; een blauwe stip geeft aan dat
de gebruiker nog niet heeft ingevuld. Na invullen verdwijnt de stip en zijn op
dat scherm de totalen te zien.

Bekijk als applicatiebeheerder de totalen en alle open antwoorden met naam:

```sh
php bin/console.php app:survey-results
php bin/console.php app:survey-results --survey=123
```

Zonder `--survey` toont het commando de opgeslagen enquêtes met hun id en periode.

De nieuwe Doctrine-mapping vereist een schema-update voordat antwoorden kunnen worden
opgeslagen. Controleer bij uitrol eerst met `composer run doctrine-try` alle
voorgestelde schemawijzigingen. Vervolgens voert `composer install` via het
bestaande `post-install-cmd` automatisch `doctrine-update` uit. Gebruik daarbij
niet `--no-scripts`; dit schema-commando past ook eventuele andere openstaande
Doctrine-schemawijzigingen toe. Als de eerdere, nog niet uitgebrachte anonieme
enquêtetabel al bestaat, stelt Doctrine voor die te verwijderen; controleer
eerst dat deze geen te bewaren antwoorden bevat.

## Speelronden en viewperiodes: huidige werking

Een Eredivisie-speelronde heeft een nummer; een SuperElf-`GameRound` is
dat nummer **binnen één viewperiode**. Het gaat dus niet om hetzelfde als een
bekerronde, die uit drie SuperElf-bekerwedstrijden bestaat.

| Onderdeel | Huidige regel |
|---|---|
| Indeling | Een bronwedstrijd hoort op basis van haar aanvang bij een viewperiode: begin inbegrepen, einde uitgesloten. Iedere viewperiode krijgt elk rondenummer waarin minstens één wedstrijd valt. |
| Samengestelde opstelling | De assemble-viewperiode begint na het samenstellen en eindigt bij de start van de transferperiode. In de transferperiode zelf wordt de opstelling aangepast. |
| Transferopstelling | De transfer-viewperiode begint na de transferperiode en loopt tot het einde van de ingestelde periode. De validator verlangt dat er tijdens de transferperiode geen bronwedstrijden beginnen. |
| Competitie | Bij het aanmaken ontstaat per `GameRound` in de assemble- én transfer-viewperiode een competitiewedstrijd; de punten worden met de opstelling van de betreffende periode berekend. |
| Beker | Iedere tweestrijd gebruikt drie speelronden. `CupCreator` kiest bij het aanmaken groepen van drie uit de beschikbare rondes per viewperiode; de indeling en uitzonderingen staan hieronder. Een bronronde die in twee viewperiodes valt, is niet uitgesloten. |
| Overlap | Begint een deel van dezelfde Eredivisie-speelronde vóór de transferperiode en een ander deel erna, dan bestaan twee afzonderlijke `GameRound`-objecten met hetzelfde nummer, één per viewperiode. Een voetballer die in beide delen speelt, kan daardoor in beide statistieken en opstellingen voorkomen. |

De competitie- en bekerverwerking is bij een gedeeld rondenummer niet volledig
van elkaar geïsoleerd: `SuperElfSyncer` zoekt poolwedstrijden op nummer en
verwerkt ze vervolgens voor beide viewperiodes. Daarbij worden bestaande scores
verwijderd en opnieuw opgebouwd; de laatste verwerking kan dus de score van de
andere periode overschrijven. De status van een ronde wordt bovendien bepaald
aan de hand van alle bronwedstrijden met dat nummer, niet per viewperiode.

De synchronisatie selecteert bronwedstrijden met een exclusieve bovengrens.
Let op: `ViewPeriodRepository::findGameRoundShells` gebruikt momenteel een
**inclusieve** eindgrens; een wedstrijd precies op de grens kan daar anders
worden weergegeven. De validator controleert op wedstrijden tijdens de
bewerkperioden en op overlappende viewperiodes, maar verbiedt niet dat hetzelfde
speelrondenummer in twee viewperiodes voorkomt.

### Standaard geselecteerde wedstrijdronde (competitiescherm)

Het competitiescherm toont standaard de actieve ronde en de ronde ervoor. De
actieve ronde is de ronde met het hoogste rondenummer waarin minstens één
wedstrijd is afgerond of bezig is. Een uitgestelde wedstrijd in een eerdere
ronde verandert dat niet. Voorbeeld: ronde 16 heeft nog één uitgestelde
wedstrijd en ronde 17 is volledig gespeeld; het scherm toont dan 16 en 17.
Is nog niets gespeeld, dan geldt de eerste ronde die nog gespeeld moet worden.
Dit staat in `GameRoundAction::fetchActive` (veld `lastFinishedOrInProgress`).
De `firstCreatedOrInProgress`-waarde voor het wedstrijdenscherm is ongewijzigd.

De relevante code staat in
[`SuperElfGameRoundSyncer`](app/Syncers/SuperElfGameRoundSyncer.php),
[`CompetitionCreator`](domain/Competitions/CompetitionCreator.php),
[`CupCreator`](domain/Competitions/CupCreator.php),
[`SuperElfSyncer`](app/Syncers/SuperElfSyncer.php) en de
[`CompetitionConfigValidator`](app/Commands/Validators/CompetitionConfigValidator.php).

## Nieuwe regel bij meerdere optredens in één speelronde

**Afgesproken ontwerp; nog niet geïmplementeerd.** Vanaf seizoen 2026/2027 telt
voor een voetballer per broncompetitie en speelrondenummer alleen zijn eerste
daadwerkelijke optreden, ongeacht viewperiode, pool, SuperElf-opstelling of
positie als basis- of wisselspeler. Gebruik de identiteit van de persoon, niet
die van een periodegebonden `S11Player`. Een optreden met nul of negatieve
punten telt ook als zijn ene optreden; niet spelen telt niet als optreden.
Een later optreden levert geen SuperElf-punten op, ook niet als de voetballer
bij de eerste wedstrijd niet in de opstelling van een deelnemer stond.

Voorbeeld: een voetballer speelt vóór de transferperiode in ronde 16 en verdient
4 punten. Na de transferperiode speelt hij voor een andere club opnieuw in
ronde 16 en zou hij 6 punten verdienen. Alleen de eerste 4 punten kunnen voor
de betreffende opstelling meetellen; de 6 punten niet. Dit geldt ook als hij
na de transferperiode als SuperElf-wisselspeler zou invallen. Staat hij pas na
de transferperiode in de opstelling, dan krijgt die deelnemer voor hem geen
punten voor ronde 16.

### Aandachtspunten voor implementatie

- Behoud de twee viewperiodes, hun eigen opstellingen en ruwe
  wedstrijdstatistieken. Beperk de **puntenbijdrage**, niet de vastlegging van
  een werkelijk optreden. Wijzig de gewone wisselregels niet stilzwijgend.
- Bepaal het eerste optreden op basis van bronwedstrijd en werkelijke
  deelname, chronologisch en met een deterministische afhandeling van gelijke
  aanvangstijden. Het resultaat mag niet afhangen van import- of
  synchronisatievolgorde. Een niet-opgestelde speler of reserve die niet in
  het veld komt, heeft nog geen optreden verbruikt.
- Dek ook twee optredens in dezelfde viewperiode af:
  [`StatisticsSyncer`](app/Syncers/StatisticsSyncer.php) vervangt nu een
  bestaande statistiek per `S11Player` en `GameRound`; de huidige unieke sleutel
  bevat geen bronwedstrijd. Onderzoek daarom de brondeelname, niet alleen de
  reeds opgeslagen periodestatistiek.
- Pas dezelfde selectie consequent toe bij rondepunten, formatieplaatsen,
  periodetotalen, seizoenstotalen, competitiewedstrijden en bekerwedstrijden.
  Houd ruwe statistieken en feitelijke wisseloptredens apart van meetellende
  punten; controleer ook badges en API/frontend-weergaven op consistentie.
- Los de hierboven beschreven verwerking op rondenummer op, zodat
  poolwedstrijden en scores bij dubbele rondenummers niet door de andere
  viewperiode worden overschreven. Beoordeel expliciet hoe een bekerwedstrijd
  met zo'n gedeelde bronronde de twee periodebijdragen verwerkt en wanneer deze
  als afgerond geldt; behoud de normale kwalificatievolgorde.
- Bij gewijzigde opstellingen, uitslagen, deelname, afgelastingen of verplaatste
  wedstrijden moet herberekening ook een eerder gekozen optreden kunnen
  vervangen. Maak de verwerking herhaalbaar en invalideer betrokken
  ronde- en periodecaches in beide viewperiodes.
- Activeer de regel vanaf 2026/2027 zonder oudere seizoenen te wijzigen.
  Inventariseer vóór eventuele herberekening de gevolgen voor bestaande
  totalen, bekeruitslagen en al toegewezen kwalificaties. Voer geen
  onomkeerbare correcties aan afgeronde competities uit zonder expliciete
  goedkeuring.
- Test minimaal: eerste optreden vóór en tweede ná de transferperiode;
  basis/wissel en wissel/basis; eerste optreden zonder punten of met negatieve
  punten; niet gespeeld gevolgd door wel gespeeld; twee optredens in dezelfde
  viewperiode; verschillende pools en seizoenen; synchronisatie in omgekeerde
  volgorde; correctie van het eerste optreden; en de gevolgen voor
  competitietotalen, bekerscores en caches. Test ook wedstrijden exact op een
  viewperiodegrens.

## Indeling van vijf bekerrondes

De beker heeft vijf rondes bij 17 tot en met 32 geldige pooldeelnemers. Iedere
bekerronde bestaat per tweestrijd uit drie wedstrijden, verspreid over drie
opeenvolgende posities in de geselecteerde Eredivisie-wedstrijdrondes. Dat
hoeven niet opeenvolgende rondenummers te zijn. Deze waarde is vastgelegd als
`BaseCreator::NrOfAgainstGamesPerRound`.

De wedstrijdrondes worden bepaald aan de hand van de wedstrijden van de
Eredivisie die binnen de viewperiode vallen. Deze worden op aanvangstijd
oplopend opgehaald en als unieke wedstrijdronden aan de viewperiode gekoppeld.

Voor vijf bekerrondes, minstens 16 assemble-rondes en precies 12
transfer-rondes verdeelt `CupCreator` de rondes als volgt:

| Viewperiode | Posities van Eredivisie-wedstrijdrondes | Gebruik |
|---|---:|---|
| Assemble | 1 | overgeslagen |
| Assemble | 2-4 | gereserveerd voor de SuperCup |
| Assemble | 5 | overgeslagen |
| Assemble | 6-8 | eerste bekerronde |
| Assemble | 9 | overgeslagen |
| Assemble | 10-12 | tweede bekerronde |
| Assemble | 13 | overgeslagen |
| Assemble | 14-16 | kwartfinale |
| Transfer | 1-3 | niet gebruikt voor de beker |
| Transfer | 4-6 | halve finale |
| Transfer | 7 | overgeslagen |
| Transfer | 8-10 | finale |
| Transfer | 11-12 | niet gebruikt voor de beker |

Daaruit volgen deze voorwaarden:

- De eerste twee bekerrondes vinden plaats in de assemble-viewperiode. De halve
  finale en finale vinden plaats in de transfer-viewperiode.
- Als na de tweede bekerronde in assemble nog minimaal vier wedstrijdrondes
  beschikbaar zijn, wordt één ronde overgeslagen en vindt de derde bekerronde
  plaats in de volgende drie rondes. Hiervoor zijn minimaal 16 assemble-rondes
  en 9 transfer-rondes nodig.
- Als assemble die ruimte niet heeft, blijft de oude verdeling actief: de derde
  bekerronde vindt dan plaats in transfer. Hiervoor zijn minimaal 12
  assemble-rondes en 13 transfer-rondes nodig.
- Elke toegewezen groep moet drie wedstrijdrondes bevatten. Als een groep niet
  volledig kan worden samengesteld, stopt het aanmaken met
  `not enough gameRounds`.
- De grenzen van de viewperiodes moeten zo zijn ingesteld dat de gewenste
  Eredivisie-wedstrijden daadwerkelijk binnen de betreffende periode vallen.
- De transferposities in de tabel gelden bij precies 12 transfer-rondes: de
  finale en halve finale worden vanaf het einde van de lijst gekozen. Bij een
  andere lengte verschuiven die posities.

De verdeling zelf staat in
[`domain/Competitions/CupCreator.php`](domain/Competitions/CupCreator.php). Het
aantal wedstrijden per bekerronde staat in
[`domain/Competitions/BaseCreator.php`](domain/Competitions/BaseCreator.php).
De chronologische selectie van Eredivisie-wedstrijdrondes staat in
[`app/Repositories/Sports/AgainstGameRepository.php`](app/Repositories/Sports/AgainstGameRepository.php)
en de koppeling aan viewperiodes in
[`app/Syncers/SuperElfGameRoundSyncer.php`](app/Syncers/SuperElfGameRoundSyncer.php).

## Een bekerronde verplaatsen

Met onderstaand commando bekijk je eerst welke bekerwedstrijden van alle pools
worden verplaatst. Voeg `--apply` toe om de wijziging op te slaan:

```sh
php bin/console.php app:reschedule-cup-round --league=Eredivisie --season=2026/2027 --from=17,18,19 --to=22,23,24
```

Het commando verplaatst uitsluitend een volledige, nog niet begonnen bekerronde,
zonder uitslagen of deelnemers te verwijderen. De oude en nieuwe Eredivisie-
speelrondes moeten nog niet begonnen zijn en de nieuwe rondes mogen niet met
andere bekerrondes conflicteren. Alle wijzigingen worden in één transactie opgeslagen.