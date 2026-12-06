# Teil D – Zahlungen / Karten / Gutscheine (Bereich 03 Abrechnung, Kürzel BIL, IDs F-BIL-300..399)

> Teildokument, wird später zusammengeführt. Nur Lesen/Analysieren des Alt-Codes in `/home/pi/pms-legacy` (Pfade unten relativ dazu). Keine Kundendaten, keine Zugangsdaten.
> Stand: wird abschnittsweise ergänzt (Abschnitt 2 zuerst).

## 0. Klärung: was ist "card"?

Im Altsystem gibt es **drei verschiedene Dinge namens "card"**, die nicht verwechselt werden dürfen:

| Name | Bedeutung | Dateien | Gehört zu |
|---|---|---|---|
| `s_cc` / "credit card" | **Kartenzahlungen (Kreditkarte/Debit)**: Transaktionsjournal + Terminal-/Online-Anbindungen | `controllers/s_cc.php`, `models/mysql/mysql_s_ccmodel.php`, `lib/payment/*`, `CardTransactionController.php` | dieser Teil |
| `s_card` | **Zimmer-/Schlüsselkarten für Türschlosssysteme** (Assa Abloy, Dormakaba, EVVA, Vingcard, Vostio, Omnitec, Hotek, Dialock, GoKi, Messerschmitt, Timelox) – KEINE Zahlung, KEINE Gästekarte, KEIN Guthaben | `controllers/s_card.php` (4266 Z.), `views/s_card/list.phtml`, `models/mysql/mysql_s_cardmodel.php` | Bereich Zimmer/Schlosssysteme, hier nur Kurzkatalog (siehe 2.F) |
| `mod_f_card` / `lib/vectron` (VGPMS) | **Gastro-Kassenanbindung**: Vectron "VGPMS" (Vectron Guest PMS Protocol): Zimmerbelastung, Gästesuche, Rabatt/Guthabenabfrage aus der Kasse | `models/mod_f_card.php`, `lib/vectron/*` | dieser Teil (POS-Anbindung) |

Weitere Zahlungsbausteine: `PayToken`/`m_paylink` (Zahlungslink), `m_payopt` (Zahlungsoption wählen), `m_ccweb4t` (Datatrans-Token), `m_stripe_card` (Stripe-Karteneingabe), `VoucherController` + `lib/payment/voucher` (Gutscheine über Provider e-guma / "info only"), `lib/gastrofix` (Gastro-POS "Rechnung aufs Zimmer").

**Zentrales Architekturmuster**: Die Zahlart wird NICHT als eigene Tabelle modelliert, sondern über **Artikel** (`s_article`) mit Feld `ACCOUNT_J` = Sondermarker: `*reader` (physisches Kartenterminal), `*reader2` (Datatrans online/Token), `*reader3` (Stripe), `*auth` (Kartenautorisierung/Pre-Auth-Marker). Die Rechnung (`s_jhead`) hat 4 Zahlungsslots `JPTYPE1..4 / JPAMOUNT1..4` (Slot 4 = offener Posten/Kredit), `JPDETAILS1..3` (bei Gutschein: `<code>|active|...`). Die Rechnungslogik steht in `models/mod_bill.php` (3865 Z.; Gesamtbereich Abrechnung, hier nur Karten-/Gutscheinteile analysiert).

## 2. Funktionskatalog

### 2.A Kartenzahlung bei der Rechnungsstellung

**F-BIL-300 Kartenzahlart erkennen und Betrag je Schnittstelle summieren**
- Zweck: Beim Abrechnen entscheidet das System anhand der gewählten Zahlart-Artikel, über welche Kartenschnittstelle bezahlt wird.
- Rollen/Rechte: jeder Benutzer mit Abrechnungsrecht; Zahlartberechtigung `s_article.U_PAY > user.U_PAY` => Fehler "Type of Payment not authorized" (`jptype<i>2`).
- Ablauf: Für jeden Slot i=1..4: Artikel lesen; `ACCOUNT_J` trim == `*reader` -> `amountreader += JPAMOUNTi`; `*reader2` -> `amountreader2`; `*reader3` -> `amountreader3`; `*auth` -> `amountauth = JPAMOUNT1`. Danach `isTerminalPayment = amountreader != 0`, `isDatatransPayment = amountreader2 != 0`, `isStripePayment = amountreader3 != 0`.
- Regeln: (a) **mehr als eine Kartenart in einer Rechnung verboten** (`getNumberOfCardPaymentTypes() > 1` -> Feldfehler `jptypecc2`). (b) Datatrans-Betrag genau 0,01 verboten ("virtual 1 cent payment forbidden", Feldfehler `jptypecc2`). (c) Terminal-Zahlung nur wenn für den POS konfiguriert (F-BIL-301) sonst Fehler `jptypecc`. (d) Mit `*auth`: wenn Rechnungsbetrag != 0 oder Artikelzeilen != 0 -> Fehler `jptypecc3`; sonst wird Slot2 = -Slot1 (Typ von Slot1) und Slot3/4 = 0 gesetzt (reine Autorisierung = Zahlung+Gegenbuchung, netto 0).
- Quelle: `models/mod_bill.php:3085-3105, 3150-3162, 3195-3212, 732-751`.

**F-BIL-301 Terminal je POS freischalten**
- Zweck: Kartenterminal darf nur an POS mit konfiguriertem Port+Kennwort genutzt werden.
- Regel: aus Code `posd` das Feld `CONTROL` (Festbreite): `substr(112,1)` = Terminal-Port (1..9), `substr(114,6)` = Terminal-Kennwort; aktiv wenn Port 1..9 und Kennwort nicht leer.
- Quelle: `lib/payment/CardTransactionConfig.php:isTerminalEnabled`.

**F-BIL-302 Kartentransaktion starten (Terminal/Datatrans/Stripe) und asynchron abwickeln**
- Zweck: Rechnung wird erst fertig gebucht, wenn die Kartenzahlung erfolgreich war; Bezahlung läuft im Browser asynchron (Polling).
- Ablauf: `billInvoice` -> Beträge prüfen (F-BIL-303) -> Rechnungsnummer-Zähler sperren (`PosIncreaseNumberCounter`, c_number-Lock) -> ggf. Gutscheine abbuchen (F-BIL-330) -> `initPaymentCardTransaction`: Terminal => `CardTransaction::forTerminalPayment(amountreader)`, Datatrans => `forDatatransBilling(amountreader2)` (negativ = Refund-Modus), sonst Stripe => `forStripeBilling(amountreader3)`; `CardTransactionService::initTransaction` startet das Terminal (siehe F-BIL-313); hat die Transaktion sofort ein Ergebnis (Fehler beim Start) -> `continueAfterCardTransaction`, sonst wird die Rechnung **eingefroren** (`preserve()` -> `PreservedBilling`, Felder inkl. amountreader/2/3/auth, Konten) und im `CardTransactionStore` (Session-Cache) abgelegt; Antwort `asyncCardTransactionKey`. Browser pollt `CardTransactionController::getAction` bis Ergebnis; danach `restore` + `continueAfterCardTransaction`.
- Nach Erfolg: Kreditinstitut-Konto bestimmen (F-BIL-304); bei Datatrans-Zahlung mit neu erzeugtem Token (nicht bei Kassenbuchung `cash`) wird Token+Ablauf im Reservierungsfeld `PINADI` gespeichert (F-BIL-318); Rechnung fertigstellen (`completeInvoice`), s_cc-Zeile schreiben (F-BIL-310).
- Vorher bei DE (SIGCREATE=6) / IT (4) / PL (5): TSE bzw. Fiskaldrucker muss erreichbar sein, sonst Abbruch (nur wenn Karten- oder Gutscheinzahlung).
- Quelle: `models/mod_bill.php:364-490, 673-690, 771-830, 865-887, 984-1355`; `controllers/CardTransactionController.php:84-95`.

**F-BIL-303 Betragsprüfung gegen Anzeige ("displayedAmounts")**
- Zweck: Verhindert, dass zwischen Anzeige und Buchung geänderte Beträge unbemerkt abgerechnet werden.
- Regel: Gesamt und amount1..4 in Cent aus Dialog == Cent aus `s_jhead` (`toCentAmount`); sonst `msgbox14`.
- Quelle: `models/mod_bill.php:637-648`.

**F-BIL-304 Kartenaussteller/Institut -> Buchungskonto**
- Zweck: Das Buchungskonto der Zahlung hängt vom Kartenaussteller (VISA, MC, ...) ab.
- Regel: Codeliste je Schnittstelle: Terminal `ccinst`, Datatrans `ccinst2`, Stripe `ccinst3`; `CONTROL[0..8]` = Konto, Beschreibung = `artd1`; Fallback-Code `*NONE`. Ersetzt in Slots 1-4 jene Konten, die noch `*reader/*reader2/*reader3` sind.
- Quelle: `models/mod_bill.php:3809-3847`.

**F-BIL-305 Zahlungszeilen im Journal erzeugen**
- Zweck: Aus den 4 Zahlungsslots werden Buchungszeilen (`s_journal`, JTYPE 'P').
- Regeln: pro Slot `addPaymentRecord`; Fremdwährungs-Rundungsdifferenz (Summe EAMOUNT der Zahlungen != `s_jhead.EAMOUNT`) wird in `EROUND` der letzten Zahlungszeile korrigiert (`round(jhead.EAMOUNT - sum, 2)`), nur wenn JTYPE='P' und gleiche JNUMBER.
- Quelle: `models/mod_bill.php:2756-2790, 2249-2380`.

**F-BIL-306 Anzahlung (Payment in advance) verrechnen**
- Zweck: Vorab geleistete Zahlungen (Artikel mit Konto `firm.ACCOUNT_P`) werden bei der Endabrechnung als Zahlung gegengebucht und der Anzahlungssaldo der Reservierung geführt.
- Regeln: Journalzeile mit `ACCOUNT_J == firm.ACCOUNT_P` und JTYPE != 'P' wird auf JTYPE 'P' gedreht, EAMOUNT/EPRICEA/ETAXA/EROUND mit -1 multipliziert; wenn `journal.AMOUNT == jhead.AMOUNT` wird `s_reser.PINAD += exchange(journal.AMOUNT, jhead.CURRENCY -> Hauswährung, PINADC)`; `PINADC` (Währung der Anzahlung) wird bei erstem Mal auf Rechnungswährung gesetzt. Außerdem "Gästeledger"-Artikel (`gledger`) und Artikel aus Liste `articlepay` werden analog zu Zahlungen gedreht.
- Salden: `s_reser.PINAD/PINADC` (Anzahlung), `CREDITOPEN/CREDITC` (offener Kredit; "Slot 4"). Slot 4 > 0 verlangt Fälligkeitsdatum `CREDITDUE` (sonst Fehler `jptype41`); bei AMOUNT>0 darf `JPAMOUNT4` nicht zu groß sein (Feldprüfung `jpamount4`/`jpamount41`).
- Quelle: `models/mod_bill.php:3543-3586, 3170-3190`.

**F-BIL-307 Rechnung mit Betrag 0 / Fehlermeldungen vor der Abrechnung (preBillChecks)**
- Regeln: Rechnung ohne Betrag und ohne Zahlung wird abgelehnt (`msgbox952`), außer AT-Sonderbelege (Start-/Monats-/Schlussbeleg, SIGCREATE=2 + JMATCH in `jmatch`-Liste -> leere Zeile mit Artikel `at_article`); Storno einer bereits stornierten Rechnung mit TRANSACT=35 -> `msgbox411`; bei Barstorno kein weiterer Check.
- Quelle: `models/mod_bill.php:237-306`.

**F-BIL-308 Storno einer Rechnung mit Kartenzahlung (Void/Refund)**
- Zweck: Beim Stornieren (Reservierung oder Kasse) wird die ursprüngliche Kartenzahlung automatisch storniert/erstattet.
- Rollen: Benutzer mit `U_VOID != 'N'`.
- Ablauf: alte s_cc-Zeile per JournalKey suchen (`getBillingTransactionByJournalKey`, nur Zeilen mit `JINVNO` gesetzt) -> `CardTransactionService::voidOrRefundOldTransaction`: Terminal-Modus => Terminal-Void (F-BIL-315); Datatrans-Modus => `cancel` (Void), bei Fehlschlag und Ursprungsmodus != Refund => `credit` (Refund), sonst Fehler; Stripe => `refund`. Stripe-Refund-Transaktionen können nicht nochmal storniert werden. Terminal-Void läuft asynchron wie F-BIL-302.
- Gutscheine: nach der Karte `handleVoucherCancellations` (F-BIL-333). Wenn Kartenstorno erfolgt ist, aber Gutscheinstorno scheitert, wird weitergebucht und nur ein Alarm-Log/Mail erzeugt (`logUnnoticedVoucherReversalFailure`).
- Quelle: `models/mod_bill.php:1428-1700, 1775-1800, 521-552`; `lib/payment/CardTransactionService.php:voidOrRefundOldTransaction`.

### 2.B Kartentransaktionen (CardTransactionController, Browser-API)

(Alle Aktionen: Form-Parameter `form` Pflicht; Transaktion wird über Session-Cache-Key `transactionKey` gefunden; Haus-DB wird per `swapDatabase` auf die Haus-Reservierung umgestellt; Fehler -> JSON `error` MsgBox mit Header aus Label `msg11`.)

**F-BIL-310 Kartentransaktion speichern (s_cc)**
- Zweck: Jede erfolgreiche Kartentransaktion wird im Kartenjournal (`s_cc`) protokolliert.
- Felder: ORG/FIRM/IDENT, JNUMBER, GUEST, JOURNAL/JOURNALNO/JOURNALPNO, JINVNO, JPOSNO, JDAYNO, `CCINST` (Institut), `CCVCX` ('' Terminal, '2' Datatrans, '3' Stripe), `AMOUNT` (Cent/100), CURRENCY, `CCTRANSR` (Transaktionsart), `CCTERM` (Terminal-ID oder letzte 8 Stellen der REG), REG, `CCDETAIL1` (`cardNo;MM/YY;bankAccount;bankCode;transactionId;paymentMethodCode;`), `CCDETAIL2` (Rohantwort Provider / Stripe-IDs `account_id=..&customer_id=..&paymentIntent_id=..`), `CARDLAST4`, `CCAID` (Acquirer-Autorisierungscode), `CCTIME/CCDATE` (Terminal: vom Terminal, sonst UTC `His`/`md`), USER (upper), CDATE/WDATE (UTC), `NOREUSE` ('Y').
- Regel CCTRANSR: Terminal Setup = `Stor`, sonst Belegnummer 4-stellig links mit 0 aufgefüllt; Stripe: Refund `Rfnd`, External `Web`, sonst `Sale`; Datatrans: Token-Erzeugung `Tokn`, Token-Prüfung `TkCh`, Void `Void`, Refund `Rfnd`, External `Web`, Zahlung `Sale` (wenn Token mit erzeugt) sonst `A->S` (Authorize+Settle).
- Rückumwandlung (`convertToTransactionResult`): Modus aus CCVCX+CCTRANSR (Terminal: negativer Betrag = Void). Provider-Rohantwort wird je nach Format geparst (OPI/CCredit/Stripe/Datatrans JSON/XML/Redirect).
- Quelle: `models/mysql/mysql_s_ccmodel.php:97-246, 283-415`.

**F-BIL-311 Datatrans-Zahlung per Redirect (Karteneingabe bei Datatrans)**
- Zweck: Zahlung online über Datatrans-Bezahlseite (Lightbox/iframe).
- Ablauf: `getAction` liefert JSON mit `paymentUrl` (`getRedirectModeUrl`), `datatransLightbox`, `hasCardOnFile`, `mustAskToUseCardOnFile`. Datatrans ruft `datatransRedirectAction` (POST, `pmsTransactionKey`) -> `handleDatatransRedirectResponse`: Erfolg => CardTransactionSuccess; Fehler => Error (bei "Referral"-Transaktion mit TransactionId zusätzlich `cancel`); sonst UserCancel. `asyncCancelAction` fängt Abbruch außerhalb des iframes ab.
- Referenznummer (`refno`): regulär `<FIRM>/<REG>/<POS upper>-<Rechnungsnr>`; Token-Erzeugung `<FIRM>/Reg-<REG>tk`; Token-Prüfung `...ck`. `refno2` = Hausname in Gästesprache (Code `cc_conf4r2`, Fallback 'E').
- Quelle: `controllers/CardTransactionController.php:142-211, 294-329`; `lib/payment/CardAccountingData.php`.

**F-BIL-312 Zahlung mit gespeicherter Karte (Datatrans-Token / Card on File)**
- Zweck: Zahlung ohne Karteneingabe mit dem in der Reservierung hinterlegten Token.
- Ablauf: `payWithCardOnFileAction` -> `payWithDatatransTokenOrCardData`: `authorize(refno, refno2, amount, token)` -> bei Erfolg `settle`; scheitert settle: `cancel` der Autorisierung, Fehlertext `msg05` (Cancel ok) oder `msg06` (Cancel fehlgeschlagen, mit TransactionId zur manuellen Klärung); Auth-Fehler `msg12`.
- Quelle: `CardTransactionController.php:214-234`; `CardTransactionService.php:payWithDatatransTokenOrCardData`.

**F-BIL-313 Kartenterminal-Zahlung starten (Provider-Dispatch)**
- Zweck: Zahlung am physischen Terminal; genau ein Provider je Haus aktiv.
- Dispatch-Reihenfolge (`initTransaction`): Payone > Adyen > Stripe Terminal (wenn aktiviert) > CCredit > OPI > EasyZVT (Fallback; ohne Konfiguration: Fehler "easyzvt settings are missing"). Payone/Adyen/Stripe liefern eine Referenz (Request-ID / PaymentIntent), die in der Transaktion gehalten wird; CCredit/OPI/EasyZVT über lokale Node-Bridge (kein Referenzobjekt, "eine Transaktion zur Zeit").
- Fehlercodes `CardTerminalException`: Verbindung fehlgeschlagen (`msg13`), Terminal belegt (`msg14`), generisch (`msg15`).
- Quelle: `CardTransactionService.php:initTransaction`.

**F-BIL-314 Terminal-Antwort abfragen (Polling) und Abschluss**
- Ablauf: `getAction` ruft bei Terminal-Transaktion ohne Ergebnis `completeIfTerminalHasResponded`: provider-spezifisches `checkForResponse`. Verbindungsfehler -> kein Abbruch (Client pollt weiter bis Timeout); andere Fehler -> `msg17`+`msg18` ("Billing aborted, but card transaction might have been completed.").
- Regeln: (a) **EasyZVT**: Betrag der Antwort muss gleich `abs(Transaktionsbetrag)` sein, sonst Alarm-Mail an Entwickler und Abbruch ("unexpected amount") – wegen Fall, dass Antwort zu anderer Transaktion gehörte. (b) **OPI**: Antwort "abgebrochen aber autorisiert" (`wasCardAuthorisedDespiteError`) -> automatische Reversal-Anforderung mit STAN der abgebrochenen Transaktion (`reverseAuthorisationFromAbortedResponse`), Bediener bekommt Text `msg17`+`msg20`, bei Fehler `msg21`. (c) Fehlerantwort -> `msg16` mit Fehlerinfo.
- Quelle: `CardTransactionService.php:completeIfTerminalHasResponded, reverseAbortedButAuthorisedOpiPayment, assertEasyZvtResponseAmountMatches`.

**F-BIL-315 Terminal-Void/Erstattung**
- Dispatch wie F-BIL-313: Payone `reversePayment(details)`, Adyen `reversePayment(transactionId)`, Stripe Terminal `refundStripeTransaction`, CCredit `submitVoidRequest(transactionId, amount, cardNo, expiry, institution, terminalId)`, OPI `submitVoidRequest(transactionId, amount, terminalId, literalTimestamp)`, EasyZVT `submitVoidRequest(receiptNo|transactionId, amount)`. Void-Transaktion hat Betrag = -Originalbetrag; Karteninfo (Nr., Ablauf, Institut) wird aus Originaltransaktion übernommen.
- Quelle: `CardTransactionService.php:startTerminalVoidTransaction, refundPayoneTransaction, refundAdyenTransaction`.

**F-BIL-316 Transaktion abbrechen**
- `cancelAction`: Stripe-Terminal => `cancelTerminalTransaction(reference)` (Reader abbrechen); andere Terminals: kein aktives Abbrechen (nur Hinweis, `mayBeCancelled` nur bei Stripe Terminal); Datatrans/Stripe-Web: Ergebnis = UserCancel.
- Quelle: `CardTransactionController.php:164-196`; `CardTransactionService.php:mayTransactionBeCancelled, tryTerminalCancel`.

**F-BIL-317 Refund über Altransaktion (Datatrans)**
- `refundViaOldTransactionAction`: sucht die Original-s_cc-Zeile per JournalKey (POST) und ruft `credit(refno, -amount, oldTransactionId)`; Fehler "refund not possible with this amount" (`looksLikeRefundNotPossibleWithAmount`) -> `msg19`. Nur Datatrans.
- Quelle: `CardTransactionController.php:237-256`; `CardTransactionService.php:refund`.

**F-BIL-318 Kartentoken erzeugen / speichern ("Card on File")**
- Zweck: Karte des Gastes einmalig hinterlegen (z. B. Garantiekarte), später für Folgebelastungen (Nachbelastung, No-Show).
- Datatrans: `initTokenCreationTransactionAction` (Modus TOKEN_CREATION, Betrag 0) -> Redirect -> `proceedAfterDatatransCompletion` schreibt s_cc-Zeile (`Tokn`, ohne Journal) und liefert `tokenInPinadiFormat`; Token wird in `s_reser.PINADI` abgelegt (Format: "<Token> <MMYY>" – Ende mit 4 Ziffern, geprüft über `looksLikeValidPinadiTokenInfo`/Regex `/.* \d{4}$/`, wirkt auch als Anzeige).
- Stripe Terminal: `initStripeCardSetupAction` (SetupIntent am Reader, Modus TERMINAL_CARD_SETUP, `Stor`) + `saveTransactionAction` (s_cc-Zeile ohne Journal).
- Quelle: `CardTransactionController.php:98-111, 198-211, 381-407`; `CardTransactionService.php`.

**F-BIL-319 Token-Prüfung (Gültigkeit der hinterlegten Karte)**
- `checkTokenAction`: Datatrans `checkToken` (Betrag 0, refno `..ck`) bei der hinterlegten Karte; bei Erfolg s_cc-Zeile `TkCh`; Maske `m_ccweb4t` zeigt "Zuletzt geprüft am ..." (letzte erfolgreiche TkCh-Zeile mit gleichem Token), Prüfen-Button deaktiviert wenn kein gültiges Token in PINADI; Button "Erzeugen" für neues Token.
- Quelle: `CardTransactionController.php:114-139`; `controllers/m_ccweb4t.php`.

**F-BIL-320 Zahlungsoption wählen (m_payopt)**
- Zweck: Dialog bei Stripe-/Datatrans-Zahlung: gespeicherte Karte nutzen oder neue Karte eingeben.
- Regeln: Bar-Reservierung (`isCash`) -> keine Optionen. Betrag > 0 (Belastung): angeboten werden "chargeable" Stripe-Transaktionen der Reservierung (SetupIntent oder PaymentIntent mit Intent-Id, nicht `NOREUSE`), **eine je Karte** (Schlüssel `cardNo + Ablauf`, jüngste gewinnt), plus Datatrans-Token aus PINADI. Betrag <= 0 (Rückzahlung): erstattungsfähige Stripe-Zahlungen (Terminal-Payment bei Institut STRIPE, Stripe Payment/External). Neue Karte nur erlaubt, außer Org `YHA` wo nur Benutzer mit Namen-Präfix `CC` neue Karten eingeben dürfen (hartcodierte Sonderregel).
- Quelle: `controllers/m_payopt.php:472-574`; `mysql_s_ccmodel.php:getChargeableStripeTransactions, getRefundableStripeTransactions`.

**F-BIL-321 Stripe: Karte neu eingeben / Stripe-Zahlung abschließen**
- `m_stripe_card`: Maske mit Stripe-Public-Key des Default-Accounts, optionale Adressprüfung (`isAddressVerificationEnabled` -> Felder PLZ/Straße). Karteneingabe über Stripe.js im Browser (PAN verlässt den Browser nicht Richtung PMS -> PaymentMethod-ID).
- `completeStripeTransactionAction`: `paymentOptionType` = `old-transaction` (Param: alte Transaktions-ID) | `datatrans-token` (Param: Token+Ablauf: Migration von Datatrans-Karten zu Stripe) | `card-entry` (Param: neue PaymentMethod-ID) -> `StripeTransactionService::completeStripeTransaction(amount, referenceNumber, option)`.
- Quelle: `controllers/m_stripe_card.php`; `CardTransactionController.php:259-292`.

**F-BIL-322 Karte "nicht wiederverwenden" markieren**
- `markNoReuseAction`: setzt `s_cc.NOREUSE='Y'` für alle Zeilen der Reservierung mit gleichem Institut + letzten 4 Ziffern + Ablauf (z. B. Gast widerruft Karte). Wirkt auf `isChargeableStripeTransaction`.
- Quelle: `mysql_s_ccmodel.php:423-444`; `CardTransactionController.php:410-415`.

**F-BIL-323 Kreditkarten-Transaktionsliste (Maske s_cc)**
- Zweck: Suche/Journal aller Kartentransaktionen eines Hauses (Abstimmung mit Acquirer).
- Rollen: Maskenrecht `s_cc`; Haus wechselbar (`setOrgFirmChangable`).
- Eingaben/Suchfelder: pos, issuer (Liste distinct `CCINST`), amount, invno (JINVNO), interface (TERMINAL/DATATRANS/STRIPE = CCVCX ''/2/3), last-4-digits, reg, type (`A->S, Rfnd, Sale, Stor, TkCh, Tokn, Web, Void`), date, Freitext `*`.
- Regeln: Datum wird lokale Tageszeit -> UTC-Intervall `[00:00, +1 Tag)` gegen `WDATE`; Freitext matcht je Mustertyp (kurz <=3 Zeichen => POS; Zahl => JINVNO/CCTERM/REG/Betrag `.00`; 4 Ziffern => CARDLAST4; `YYYY-MM-DD` => Datum; Dezimal mit Komma/Punkt => Betrag; Schnittstellenname); Ergebnis `ORDER BY PKEY DESC LIMIT n`. Spalten: pos, jinvno, cccardno, amount, ccsavedate (Labels `s_cc`).
- Quelle: `controllers/s_cc.php:38-155`; `mysql_s_ccmodel.php:498-650`.

**F-BIL-324 Erstattungsfähige Datatrans-Transaktion auswählen (m_cc_select)**
- Dialog "Transaktion auswählen" (Form `m_ccweb4`): zeigt Datatrans-Zahlungen der Reservierung, deren Rechnung `s_jhead.jstate='2'` hat (JSTATE '2' = fertig abgerechnete Rechnung; leer = offen; in `mod_bill` ist `isVoid()` = JSTATE==2, d. h. nur abgerechnete Rechnungen können storniert werden), `JINVNO` gesetzt und `AMOUNT>0` zur Auswahl für Rückerstattung auf alte Karte (F-BIL-317); Meldungen `msg03`/`msg10`.
- Quelle: `controllers/m_cc_select.php`; `mysql_s_ccmodel.php:446-466`.

**F-BIL-325 Zahlungslink (Paylink) erzeugen**
- Zweck: Anzahlung/Zahlung per Link an den Gast (Mail), Bezahlung auf externer WCI-Zahlungsseite.
- Rollen: Maskenrecht `m_paylink`; auch aus Mailvorlage (`a_mails.php:790`).
- Eingaben: E-Mail (Default Gast-E-Mail), Beschreibung, Betrag, Währung, Ablauf in Tagen (`payexpiry`, Default aus Einstellung).
- Regeln: Betrag in Cent = `round(amount*100)`; Währung Default = Systemwährung; Ablauf = lokales Heute 00:00 + 1 Tag + n Tage (Haus-Zeitzone) als Unix-Timestamp, 0 = unbegrenzt; E-Mail nur wenn > 5 Zeichen, sonst Gast-E-Mail. Token = AES-128-CTR (zufälliger IV, Base64URL) über `org|firm|house|ident|regnr|amount|currency|desc|language|name|mail|expiry|WCIEXT` ; "house" = `s_internet.IN_HOUSE` (IS_RESER=1) – ohne Internet-Zeile kein Link. Link: `https://<IN_SERVER ohne "mail">/wci/pay/<token>` oder abweichende Domain aus Default `paytok_url`.
- Quelle: `controllers/m_paylink.php`; `lib/paytoken.php:60-129`; `lib/cryptor.php`.

**F-BIL-326 Eingang Online-Zahlungen (Import aus Webbuchung/Paylink)**
- Zweck: Zahlungen, die über die Online-Buchung/Paylink eingegangen sind, werden bei Datenimport als Anzahlung verbucht und ins Kartenjournal geschrieben.
- Ablauf (`m_internet::createPayment`/`createExtraPayments`): Währung der Zahlung muss auf die ersten 3 Zeichen der Hauswährung passen, sonst nicht importiert (Log); Konten aus Code `atransact` (`CONTROL`: Byte 20 = Soll/Haben 'C', 30-38 = Konto J, 40-48 = Konto C, 52 = USt-Rechnung 'Y'); flexibles Gegenkonto aus Code `payprov` des Providers; Zahlartikel nach Konto (Bar: `PTYPE=0`); erzeugt Rechnung `s_jhead` mit JSTATE '2', TRANSACT '35', zwei Gegenbuchungszeilen; passt `PINAD` an (siehe F-BIL-306) und `CREDITOPEN`; je Online-Provider s_cc-Zeile: Datatrans (`addRecFromCRS`: CCVCX '2', CCTRANSR 'Web', `CCDETAIL2` = `merchantId=..&uppTransactionId=..` ohne Aufbereitung) oder Stripe (`addRecFromStripe`: CCVCX '3', 'Web', `xxxxxxxxxxxx`+last4). Reservierung nicht gefunden -> Fehler 184 + Nachricht `in_msg PF`; Reservierung gesperrt -> 185 `PL`, Retry beim nächsten Lauf. Nicht gebuchte Zahlung -> Warnung/Log.
- Quelle: `controllers/m_internet.php:4622-4800, 5158-5600`; `mysql_s_ccmodel.php:24-86`. (Tiefenanalyse des Imports gehört in den Bereich Online-Buchung.)

### 2.C Gutscheine (Geschenk-/Wertgutscheine, Provider e-guma)

Hinweis: "Voucher" meint hier **Wertgutscheine als Zahlungsmittel** (externer Provider e-guma, CH). Nicht zu verwechseln mit dem "Event-Voucher" (Leistungsgutschein für Lieferanten/Veranstaltungen: `EventVoucherMailDataAction`, `lib/schedule/EventVoucherReportData.php`, nicht analysiert, gehört zu Events/Mail).

**F-BIL-330 Gutschein-Zahlarten konfigurieren / Aktivierung**
- Zweck: Welche Zahlart-Artikel sind Gutscheinzahlungen und bei welchem Provider.
- Regeln: Feature nur wenn Systemeinstellung `voucher == 'Y'`. **e-guma**: Code-Gruppe `e_guma`, Codes `ptype1..3` mit Festformat `CONTROL = "<Zahlart-Artikelname>;<API-Key>;<Währung>[;all_products=true]"` (unvollständige Zeilen werden ignoriert); Produktcodes `prod*` mit `CONTROL = "<product_id>;<Zahlart1>,<Zahlart2>,..."` (erlaubte Zahlarten) und Anzeigename in der Beschreibung. Ohne `all_products=true` sind nur Produkte erlaubt, die der Zahlart zugeordnet sind (`voucherTypeIdRestrictions`). **info_only**: Code-Gruppe `vouch_info`, `ptypeN` -> nur Anzeige, keine Provider-Buchung. Endpunkte `getConfigAction` (Zahlart -> Provider `e_guma|info_only`, plus veraltetes `paymentTypeNames`, "entfernen nach 2025-08-01"), `getEGumaConfigAction` (Zahlart + Produktrestriktionen).
- Quelle: `controllers/VoucherController.php:14-51`; `lib/payment/voucher/eGuma/EGumaConfig.php`; `infoOnly/InfoOnlyVoucherConfig.php`. Beachte: **API-Schlüssel liegt im Klartext in der Codetabelle** (`CONTROL`).

**F-BIL-331 Gutschein abfragen (Info/Restwert)**
- Zweck: Beim Erfassen der Zahlung Code eingeben, Restwert/Status anzeigen.
- Eingaben: `voucherCode`, `paymentType`. Code wird normalisiert: Großbuchstaben, Bindestriche entfernt, in 4er-Blöcke mit `-` getrennt (`EGumaUtils::formatCode`).
- Ablauf: `GET /vouchers/{code}/info.json` (Name, Beschreibung, `valid_until`) -> `balance.json` (`is_redeemable`, `balance_in_cents`, `total_amount_in_cents`, `product_id`, `currency`, `message`) -> `charge_status.json` (aufladbar) -> `deactivate_status.json` (deaktivierbar). Bei "nicht vorhanden" -> Fallback `depot_vouchers/{code}/activate_status.json`: kann ein inaktiver Gutscheincode aktiviert werden (`canBeActivated`; `freeAmount` => freier Betrag, sonst `activationAmountInCents`)?
- Regeln: Währung des Gutscheins muss der konfigurierten Provider-Währung entsprechen, sonst harter Fehler. Antwort JSON: voucherCode/Name/TypeId/TypeName(lokal)/balanceInCents/currency/isRedeemable(+Message)/isChargeable(+Message)/canBeActivated/activationAmountInCents/expirationDate/success. Fehlertexte lokalisiert über Label-Codes `msgbox02..11` der Form `s_voucher`.
- Quelle: `VoucherController.php:54-95`; `ProductionEGumaService.php:getVoucherInfo...`; `ProductionEGumaApi.php`.

**F-BIL-332 Gutschein einlösen / aufladen / aktivieren bei Rechnungsstellung**
- Zweck: Zahlart "Gutschein" in der Rechnung bucht beim Provider ab (Einlösung), lädt auf (Verkauf eines Gutscheins) oder aktiviert (Verkauf eines Depot-Gutscheins).
- Ableitung der "Intents" aus den Zahlungsslots 1-3 (`JPTYPEn`, `JPDETAILSn` = `<code>|active|...`; Slot 4 nie): nur wenn `JPTYPEn` eine Gutschein-Zahlart ist. `JPAMOUNT > 0` und aktiv => **Payment (Einlösung)**; `<= 0` und aktiv => **Charge (Aufladung)** mit `-Betrag`; nicht "active" => **Activation** mit `-Betrag`. Referenznummer `<FIRM>/<REG als Integer>/<POS>-<Rechnungsnr>` (bei Barbuchung REG=0 auf Wunsch SJH).
- Prüfungen vor Buchung (`validate`, auch in `preBillChecks`): Betrag != 0; Einlösung: nicht negativ, Gutschein einlösbar, Währung gleich, Restwert >= Betrag; Aufladung: nicht negativ, aufladbar, Währung gleich; Aktivierung: nicht negativ, aktivierbar, Währung gleich, bei festem Aktivierungsbetrag exakt dieser Betrag. Kombinationsregeln (`VoucherCombinationChecks`): Einlösung und Aufladung/Aktivierung in **derselben** Rechnung verboten (`REDEEM_AND_CHARGE`), derselbe Gutscheincode doppelt verboten (`DUPLICATE_CODE`).
- Ablauf Provider: Einlösung `POST redeem.json {amount_in_cents, reference_number}` -> `redeem_token` + neuer Saldo; Aufladung `charge.json {amount_in_cents, reference}` -> `charge_token`; Aktivierung `depot_vouchers/{code}/activate.json`; bei **Gutschein mit freiem Betrag** zweistufig: erst Aktivierung mit 0, dann `charge` mit dem Betrag (weil sonst der Bonus-Prozentsatz nicht angerechnet wird). Rückgabe mehrerer Ergebnisse; nur das letzte darf Fehler sein.
- Reihenfolge in der Abrechnung: Gutscheine vor Karte; scheitert ein Gutschein -> keine Kartenzahlung, Rechnung nicht gebucht, bereits erfolgte Gutscheinbuchungen werden rückgängig gemacht (F-BIL-333).
- Protokoll: Tabelle `s_voucher` (F-BIL-334). Buchhaltungsnummern (Journal/Rechnungsnr/Tag) werden erst bei erfolgreicher Rechnung nachgetragen (`setAccountingNumbers`), da vorher nicht bekannt.
- Quelle: `models/mod_bill.php:579-620, 457-476`; `VoucherService.php:validate/process`; `VoucherCombinationChecks.php`; `ProductionEGumaService.php:process*`.

**F-BIL-333 Gutscheinbuchung rückgängig machen (Storno / Fehler)**
- Zweck: Bei Rechnungsstorno oder Abbruch werden Gutscheinbuchungen umgekehrt.
- Regeln: Reversal-Intent je erfolgreicher Buchung (`getReversalIntents`) in **umgekehrter Reihenfolge**: Einlösung -> `cancel_redemption` (redeem_token + Betrag), Aufladung -> `cancel_charge` (charge_token), Aktivierung -> `deactivate`. Ausnahme: leere Aktivierung (Betrag 0), zu der eine passende Aufladung existiert (freier Betrag, 2-stufig), wird NICHT deaktiviert (nach Aufladung nicht mehr möglich) – nur die Aufladung wird storniert. Stornos von Stornos sind verboten (RuntimeException). Bei Storno einer Rechnung werden die Reversal-Intents aus den gespeicherten `s_voucher`-Zeilen der alten Rechnung (JournalKey) berechnet. Fehler beim Reversal: war eine Karte schon erstattet oder mehrere Reversals => weitermachen und nur loggen/Alarm (`logUnnoticedVoucherReversalFailure`); sonst Storno scheitert.
- Quelle: `VoucherService.php:getReversalIntents, containsMatchingCharge`; `VoucherTransactionResult.php:getReversalIntent`; `mod_bill.php:521-552, 1276-1300`.

**F-BIL-334 Gutschein-Transaktionsprotokoll (s_voucher) und Berichtshilfen**
- Tabelle `s_voucher`: PKEY, ORG/FIRM/IDENT, REG, GUEST, JNUMBER, JOURNAL/JOURNALNO/JOURNALPNO, JPOSNO, JINVNO, JDAYNO, `JPTYPE` (Zahlart), `TRANSACTION_TYPE` (`PAY`, `PAY_CANCEL`, `CHARGE`, `CHARGE_CANCEL`, `ACTIVATE`, `DEACTIVATE`), `VOUCHER_CODE` (Klartext!), AMOUNT/OLD_BALANCE/NEW_BALANCE (decimal 13,2 = Cent/100), CURRENCY, `TRANSACTION_ID` (redeem-/charge-token), `REVERSED_TRANSACTION_ID`, `REFERENCE_NO` (NOT NULL), `ERROR_CODE` (<=25 Zeichen laut Migration, Kommentar sagt 30), `ERROR_MESSAGE`, `DETAILS`, USER, CDATE (0000-00-00 = nie geändert), WDATE (UTC). Auch Fehlversuche werden gespeichert.
- Report-Helfer: `getOldAndNewBalances(JournalKey)` (Voucher-Code, alter/neuer Saldo je Beleg, für Rechnungsdruck), `obfuscateCode` (alle Buchstaben/Ziffern außer den letzten 4 -> `X`, Trennzeichen bleiben).
- Quelle: `models/repositories/VoucherTransactionRepository.php`; `migrations/20241015000000_create_voucher_table_updated3.php`; `VoucherReportHelper.php`; SAP-Export nutzt voucher (`lib/export/sap/sapExport00537.php`, nicht analysiert).

**F-BIL-335 Fehlercodes Gutschein** (`VoucherError`): API_ERROR, NO_SUCH_VOUCHER, NOT_REDEEMABLE, NOT_CHARGEABLE, CANNOT_BE_ACTIVATED, CANNOT_BE_DEACTIVATED, INSUFFICIENT_BALANCE, INCOMPATIBLE_CURRENCY, NEGATIVE_REDEMPTION/CHARGE/ACTIVATION_AMOUNT, INVALID_ACTIVATION_AMOUNT, REDEEM_AND_CHARGE, DUPLICATE_CODE, ZERO_AMOUNT, EXCEPTION. HTTP 400 mit Text "Der Gutschein ist nicht vorhanden." / "The voucher was not found." / "Der Betrag ist zu hoch." / Muster "The voucher with the code '...' was not found." werden **am Fehlertext** erkannt (fragil, Textvergleich auf deutsch/englisch).
- Quelle: `VoucherError.php`; `ProductionEGumaApi.php:handleEGumaApiError`.

### 2.D Provider-Anbindungen (Kartenschnittstellen)

Konfiguration aller Provider liegt **nicht in .env/Config, sondern in der Codetabelle (`c_code`, Feld `CONTROL`, Festformat mit `,` oder `;` getrennt, je Arbeitsplatz über `physicalClientNo` mit Fallback auf Haus)**. Auswahl der Schnittstelle erfolgt durch "ist konfiguriert" (nicht durch einen Schalter): Reihenfolge siehe F-BIL-313. Provider mit Node-Bridge: Ein lokaler Node-Dienst (`http://<host>:<port>/run|response`) spricht das Terminal; PMS pollt per HTTP.

**F-BIL-340 Datatrans (online, Redirect/Lightbox, Token, Auth/Settle/Cancel/Credit/Validate)**
- Konfig (Codes im Formular `m_ccweb4`): `cc_conf4` = `AuthXmlEndpoint,ProcessorXmlEndpoint,mustAskToUseToken(Y),['lightbox']`; `cc_conf4w` = `RedirectBaseUrl,MerchantId,Sign,LocalTcpPort[,MerchantPassword]`; `cc_conf4h` = HMAC-Key (hex); `cc_conf4j` = JSON-API-Basis-URL (falls gesetzt -> JSON-API, sonst alte **XML-API** `DatatransXmlApi`); `cc_conf4p` = Proxy-URL, die als Rücksprung-URL dient (Rückgabe per GET statt POST).
- JSON-API (Basic-Auth merchantId:password): `POST /v1/transactions/authorize` (Karte als Alias+Ablauf oder **PLAIN Kartennummer**), `/{id}/settle`, `/{id}/cancel`, `/{id}/credit`, `/v1/transactions` (Init, `autoSettle: true`, Redirect-URLs), `/v1/transactions/validate` (Token-Prüfung).
- Redirect-Modus: URL mit `merchantId, amount(cents), currency, refno, refno2, pmsTransactionKey, sign, successUrl/errorUrl/cancelUrl, uppWebResponseMethod, useAlias=yes, uppReturnMaskedCC=yes, language, form`; Aliasmodus (`uppAliasOnly=yes`, ohne `reqtype=CAA`) für Token-Erzeugung. Signatur: ohne HMAC feste `sign`; mit HMAC `HMAC-SHA256(merchantId + "uppAliasOnly" + currency + refno)` bzw. `HMAC-SHA256("noAlias" + merchantId + amountCents + currency + refno)` mit `hex2bin(hmac)`.
- Rücksprung-URL: `<http|https>://<Host>/CardTransactionController/datatransRedirect` (https wenn SSL oder Host enthält `assd.com`/`yha`; Host aus `HTTP_X_FORWARDED_HOST`/`HTTP_HOST`).
- Kartenmarken-Mapping `pmethod -> Institut`: AMX->AMEX, ELV->DEBIT, DIN->DINERS, JCB->JCB, ECA->MASTER, VIS->VISA, sonst `*NONE`.
- Token = "Alias" (32 Zeichen = neu; andere Länge = **Legacy-Token** `isLegacyToken`); Rohantwort des Redirect wird als URL-codierter POST-String in `s_cc.CCDETAIL2` gespeichert (enthält `aliasCC`, `maskedCC`, `expiry`, `uppTransactionId`, `acqAuthorizationCode`, ...).
- Quelle: `lib/payment/datatrans/*`.

**F-BIL-341 Stripe (Online-Karte, Karte-im-Datei, Terminal "card_present")**
- Konfig: Codes `stripedflt` (Default-Account-ID), `stripepkey`/`stripeskey` (Public/Secret Key je Account; Schlüssel = letzte 15 Zeichen der Account-ID), `stripecfg` = `key=value,...` (`addressVerification`, `terminalEnabled`, `motoNewCard`(Default true), `motoDatatrans`(Default true)), `pci_proxy` = URL;ApiKey;MerchantId (Datatrans PCI-Proxy). Terminal-ID via `getTerminalId()` (Konfig).
- Flüsse: (a) **Neue Karte** (PaymentMethod-ID aus Stripe.js): neuen Customer, PaymentIntent confirm=true, `setup_future_usage: off_session`, optional `moto: true`; (b) **Wiederholte Belastung alter Karte**: aus altem Intent -> Payment-Method+Customer, neuer PaymentIntent `off_session: true, confirm: true`; (c) **Migration Datatrans-Token -> Stripe**: Token wird über den Datatrans PCI-Proxy gegen Stripe-Token (`/v1/tokens`) getauscht, Customer mit `source`, PaymentIntent (MOTO); (d) **Terminal**: PaymentIntent `payment_method_types: [card_present]` am Reader, Polling `checkIfTerminalPaymentIsComplete`, Abbrechen (`cancelTerminalTransaction` + Intent cancel); Karte hinterlegen = SetupIntent am Reader; (e) **explizite Kartendaten** (`makePayment` mit `CardData`: Nummer/Ablauf/CVC -> `tokens->create` -> `charges->create`) – im UI nicht erreichbar (kein `new CardData` außerhalb Tests), toter Pfad; (f) Refund `refundPayment(account, paymentIntent|charge, amount)`.
- Stripe-API-Version fest `2022-11-15` (veraltet); Währung `translateCurrency`; Referenz im `description`.
- Quelle: `lib/payment/stripe/*`.

**F-BIL-342 Adyen Terminal API (Cloud, async)**: Konfig `adyen_key` (API-Key), `adyen_url` (Basis-URL), `adyen_pos` = `PointOfSaleId;TerminalId` (je Arbeitsplatz mit Fallback). `startPayment` (nur positiv; Request-ID 10 Zeichen aus eindeutigem Alphabet), `checkForResponse` via `TransactionStatus` (InProgress -> weiter pollen; NotFound/Cancel/Failure -> Fehler; Rejection "Is terminal connected?"), Reversal `MerchantCancel` mit `TransactionID|TimeStamp` aus `transactionId`. Unerwartete Statusantworten lösen **Alarm-Mails an einen Entwickler** aus (Empfänger im Code hartkodiert). Betrag als float (cents/100). Quelle: `lib/payment/adyen/*`.

**F-BIL-343 PAYONE Cloud Connector ("Gustaffo", async)**: Konfig `payone` = `baseUrl;customer;serviceProvider;emvTerminal;hotelID;hotelIDType;apiKey` (führendes `#` deaktiviert), `payone_pw` = API-Secret (separat), `payone_trm` je Arbeitsplatz überschreibt Terminal. Endpunkte `POST /<customer>/initpay` (Betrag in Cent als String, `resNo` = Referenz) -> `requestID`; `GET /paystatus?requestid&serviceProvider` (state 0 läuft, 1 ok, 2 Fehler); `POST /reversal` (transactionID, amount, authorizationCode). Header `X-Gustaffo-API-Key/Secret`; konstanter Benutzer `pms`. Kommentar im Code: Annahme "initpay = EMV-Terminalzahlung" ist **nicht mit dem Anbieter bestätigt**. Negativbeträge nicht unterstützt (Erstattung nur über Reversal einer alten Zahlung). Quelle: `lib/payment/payone/*`.

**F-BIL-344 OPI (Oracle Payment Interface) über Node-Bridge**: Konfig `secpos2` = `terminalIp;terminalPort;deviceRequestServerPort;registerNo;timeoutSeconds;simulation(Y);logging(Y);deactivated(Y);nodeHost;nodePort`. `POST run` `requestType` `CardPayment`/`PaymentRefund` (negativ)/`PaymentReversal` (mit `transactionNo` = STAN, terminalId, literalTimestampValue); `GET response?registerNo` (404 = noch nichts). 503 = Terminal belegt. Mapping Kartenkreislauf (`germandebitelv/olv/poz/maestro/girocard/...` -> `EC`; mastercard/eurocard -> MASTER; amex; visa/visaelektron; diners; jcb; vpay) sonst `*NONE`. Sonderlogik "aborted but authorised" (F-BIL-314). Quelle: `lib/payment/opi/*`.

**F-BIL-345 EasyZVT (ZVT-Protokoll, Node-Bridge)**: Konfig `easyzvt` = `bridgeHost,bridgePort,terminalIp,terminalPort,kasseNr,licence`; Aufruf `POST run` mit `Funktion` 0 = Zahlung, 3 = Storno (`StornoBetrag`, `StornoBelegNr`), 4 = Gutschrift (negativer Betrag), `Dialog=3`, `COM=LAN`; `GET response?KasseNr`. Institut aus ZVT-Kartentyp-ID: 5 EC, 6 MASTER, 8 AMEX, 9 DEBIT, 10 VISA, 12 DINERS, 14 JCB, 30 GK(Geldkarte), 46 MAESTR, sonst erste 6 Zeichen des Namens. Liefert auch Bankkontonummer/BLZ (ELV). Quelle: `lib/payment/easyZvt/*`.

**F-BIL-346 CCredit (Node-Bridge, "cCredit")**: Konfig `ccredit` = `host;port;apiUser;posId;cCreditUrl`, Passwort aus `ccreditpw`. `POST run` `requestType` `payment` (Betrag vorzeichenbehaftet gesendet; Erstattung über Void) / `reversal` (transactionNumber, cardNo, expiry `YYMM`, terminalId, applicationLabel). Institut = erste 6 Zeichen des `applicationLabel` in Großbuchstaben. Quelle: `lib/payment/ccredit/*`.

**F-BIL-347 Einheitliches Ergebnismodell**: `CardTransactionDetails` (transactionId, cardNo (maskiert), amount, receiptNo, rawResponse, externalPaymentMethodCode, institution, acquirerAuthorizationCode, token, tokenCreated, cardExpiry, terminalId, date/time, bankAccountNo/Code, stripeTransactionDetails); `CardTransactionResult` = Success(mode, details) | Error(message) | UserCancel; `CardAmount` (int Cent + Währung, `negate/absolute`), `CardExpiry` (MM + 2-stelliges Jahr, Parser für `MMYY`, `MM/YY`), `CardTransactionStore` (Session-Objekt `CCachedObject`: laufende Transaktionen unter fortlaufender Nummer `1,2,3...`), Modi: Datatrans 1-6 (Payment, TokenCreation, TokenCheck, Void, Refund, External), Terminal 10-12 (Payment, Void, CardSetup), Stripe 20-22 (Payment, Refund, External). Modus-Bereiche bestimmen die Schnittstelle (`<10` Datatrans, `10-19` Terminal, `20-29` Stripe).
- Quelle: `lib/payment/CardTransaction*.php`, `CardAmount.php`, `CardExpiry.php`.

**F-BIL-348 Betriebs-/Fehlertexte aus Labeltabelle**: Alle Fehlertexte kommen aus Labels der Maske `m_ccweb4` (Sektion FC, `msg03..msg21`; Fallbacktexte englisch im Code); Zahlungsreferenz2 aus Code `cc_conf4r2` (mehrsprachig). Quelle: `CardTransactionConfig.php`.

### 2.E Gastro-/Kassen-POS-Anbindungen (Zimmerbelastung)

Gemeinsames Muster (alle drei): Das Restaurant-/Kassensystem findet den eingecheckten Gast (Zimmer/Name) und **bucht den Verzehr als offenen Posten (`s_reser_pr`) auf die Reservierung**; die Reservierung wird als "offen abzurechnen" markiert (`setBilled('O')`); der Posten wird mit `LOCKED='Y'`, `BILLIT='42'`, `BILLTIMES=1`, `BILLDATE` = Verkaufsdatum, `INFO` = Belegreferenz, `PRICEA/PRICEC` = Betrag/Währung, `ARTICLE` = konfigurierter Sammelartikel, `ARTD1` = Text angelegt (Klasse `DiningChargeProcessor`, `lib/invoice/DiningChargeProcessor.php`: ITEMID = letzte ITEMID+1; Betrag `number_format(cents/100, 2)`). Die Reservierung wird dabei kurz gesperrt (Dialog-ID je Anbindung: Gastrofix `CLockHelper::GASTROFIX_DIALOG_ID`, Vectron 700, Hotapi `HOTAPI_SALE_COLLECTOR_DIALOG_ID`) und über `updateReserTable/updateReserPrTable` gespeichert. Der Posten wird dann im normalen Abrechnungsablauf (F-BIL-302 ff.) auf die Gastrechnung genommen. Systembenutzer: `*GASTROFIX`, `*VECTRON`.

**F-BIL-350 Gastrofix "InvoiceToRoom" (Rechnung aufs Zimmer buchen)**
- Zweck: Gastro-Kasse Gastrofix schiebt Restaurantrechnung auf Zimmer.
- Schnittstelle: HTTP-POST XML an `api.php` (Action `gastrofix`) im Format `<method name="..."><authentication clientkey="..."/>...`. Methoden: `GetVersion` (liefert `version number=2.14`, `server product=ASSD`), `RoomsGetList` (veraltet, leere OK-Antwort), `RoomsLookupList`, `InvoiceToRoom`. Fehler: `<response status="failed"><err code="103.10" msg=.../></response>` (immer Code `103.10`, außer Formatfehler/unbekannte Methode: leer).
- Authentifizierung: `clientkey` muss gleich `c_code pmsgf/clientKey` sein (einfacher `!==`-Vergleich); Artikel für Buchung = `c_code pmsgf/article`.
- InvoiceToRoom: `resid` (= `s_reser.REG`), `invoice.invoicenumber`, `invoice.datetime`, `invoice.currency`, `invoice.total` (Cent = round(total*100)). Reservierung per REG suchen (sonst Fehler "Reservation not found"); Sperre (sonst "being edited by another user"); Referenz `INFO = "<Rechnungsnr> / <datetime>"`; Buchungsdatum = lokales Datum des Hauses (nicht Rechnungsdatum). **Keine Dublettenprüfung** (anders als Vectron).
- RoomsLookupList (Gästesuche an der Kasse): Parameter `status` (Default nur eingecheckt `CHECKIO='1'`), `field` (`FULL`|ROOM|PHONE|ADDRESS|NAME|EMAIL) und `pattern`; Vergleich **exakt gleich, case-insensitiv, getrimmt** (keine Teilsuche); `FULL` = ROOM/PHONE/STREET/NAME/EMAIL; Antwort `<rooms><room guestname id name resid/>`; Datenquelle `s_cash::getCheckinsForGastrofix(org, firm, regdate)`.
- Protokoll: jede Anfrage + Antwort + Dauer in Tabelle `pmsgf_log` (WDATE, RQTYPE, INI, REQUEST, RESPONSE, SEC).
- Quelle: `lib/gastrofix/*`; `controllers/api.php:153-160, 2586`.

**F-BIL-351 Vectron VGPMS (Hotel-Finanzweg der Vectron-Kasse)**
- Zweck: Vectron-Kasse (Protokoll VGPMS 1.2, JSON über TCP) sucht Hotelgäste, bucht auf Zimmer, storniert Belege.
- Architektur: TCP<->HTTP-Brückendienst (`external/vectron/vectronserver.cjs`, nicht im Repo-Auszug) ruft `api.php` Action `vectron` je Nachricht; Header `X-Api-Key` muss einem Code `vectronkey` entsprechen (401 sonst), `X-Vgpms-Connection-Id` = Session; Zustand (`VgpmsMessageProcessor` inkl. Handler) wird 300 s (`VECTRON_SESSION_TTL`) in `CCache` gehalten.
- Nachrichten (`ClassName`): `Information` (InfoType: 1 Zimmernummer, 2 Mitgliedsnummer, 3 Kartendaten, 4 AccountID; fehlender InfoType = kein Hotelfinanzweg), `RequestReply` (Gastwahl bei mehreren Gästen im Zimmer), `Details`/`PartialPayment` (Zahlungsdetails: TransNo, UID, ECRName, OperatorNo, GcNo(Tisch), AccountID, PLUs, Voucher, Departments, Medias, Tip, DiscTotal, Total), `InvVoid` (Beleg-Storno), `AccessLevelCheck`; `LoadCard`/`BalanceCheck` sind auf Wunsch **deaktiviert** (Code vorhanden, `case` auskommentiert). Antworten `Confirm`/`Request`/`Information confirm` mit `ErrorCode/ErrorText`, `DetailsNeeded`, `Discounts`.
- Gastsuche: nur Zimmernummer (`s_reser_rb.ROOM` + `s_reser_p.CHECKIO='1'`, GROUP BY REG) und AccountID (= `s_reser.REG`); **Mitglieds-/Kartensuche liefert immer "nicht gefunden"** (PMS kennt kein Kundenbindungs-/Guthabenmedium); Kreditlimit gibt es nicht (`limitReached=false`).
- Buchen: Artikel/Währung aus `c_code vectron/article`, `vectron/currency` (Default EUR); Artikel muss im Artikelstamm existieren, sonst Fehler 1 "nicht konfiguriert" (pro Buchung neu gelesen). Betrag = `details.total` (Summe, keine PLU-Einzelbuchung!). Referenz `INFO = trim(ECRName + ' #' + TransNo)` auf 40 Zeichen, `ARTD1 = ECRName` auf 30 Zeichen. **Idempotenz**: gleicher `*VECTRON`-Posten mit gleicher INFO und gleichem Vorzeichen existiert bereits -> nicht erneut buchen (TCP-Retry). **Storno** (`InvVoid`) = betragsgleicher Gegenposten (negativ, Präfix "Storno ", gleiche TransNo -> Vorzeichen unterscheidet), Originalposten nicht auffindbar gespeichert. Fehlercodes: 1 fachlich, 999 intern. Log `logs/vectron.log`. Fehlt `accountId` -> OK ohne Buchung.
- Quelle: `lib/vectron/*`; `controllers/api.php:593-650`.

**F-BIL-352 Gastronovi/Hotapi: Check-in-Sync + Umsatzübernahme**
- Zweck: Gastro-System Gastronovi (REST "Hotapi", `https://hotapi.io/api/v1`, API-Key aus `c_code hotapi_api`) bekommt die aktuellen Check-ins (Zimmer + Name) und liefert abgeschlossene Verkäufe zurück, die auf Zimmer gebucht werden.
- Aufruf: Cron-Controller `GastronoviSyncController` (`cronUserLogin`): `syncCheckinsAction` (Check-ins via `s_cash::getCurrentCheckins`, Zimmer `substr(room,0,6)`, Referenz = ReservationKey + Zimmer), `collectSalesAction` (`HotapiSalesCollector::collectFreshSales`).
- Umsatz: je Verkauf je Zahlung: Reservierungssperre (alle beteiligten, sonst später erneut), Dublettenprüfung über `JDAYNO='G'+saleId` (max. 10 Zeichen, sonst letzte 9 Stellen), alles in **einer DB-Transaktion**, danach `confirmSale`; Verkauf ohne Hotelbezug -> `skipSale`. Posten wie Muster oben; `INFO = sale.number`, Artikel = Zuordnung Kostenstelle -> Artikelnummer (`HotapiArticleNoProvider`), `ARTD1 = "Gastronovi <Zimmer>"`, Datum = `closedAt`. (Neue Variante `DiningChargeProcessor` wird erst bei nächster Änderung übernommen -> Duplikat im Code.)
- Quelle: `controllers/GastronoviSyncController.php`; `lib/hotapi/*` (nur `HotapiSalesCollector`/`HotapiConfig` analysiert).

### 2.F Zimmer-/Schlüsselkarten (`s_card`) – Kurzkatalog (gehört fachlich zu Zimmer/Schlosssysteme)

Maske `s_card` (`controllers/s_card.php`, 4266 Z.; `Cf_card` in `models/mod_f_card.php`; Tabelle `s_card` via `mysql_s_cardmodel.php`): Verwaltung und Ausgabe von **Türkarten** für Zimmer/Betten (v. a. Hostel-/Gruppenbetrieb, Betten-Karten). Keine Zahlungsfunktion.

**F-BIL-360 Kartenkonfiguration je POS** (`Cf_card::getCardConf`): Codes `card_conf` (Komma-Liste: 0 Kartensystem, 1 Maschine/IP, 2 Encoder-Adresse, 3 Karten je `B`ett oder `R`aum, 4 Remote-Port, 5 User-Timeout (Zeit zum Einführen der Karte)), `card_clsid` (Klassen-/Programm-ID), `card_conf2` (Zusatzdaten), Freischaltung `card_enabl` (`Y`, `I`, sonst `N`), POS-spezifisch mit Fallback leer. Quelle: `models/mod_f_card.php`.
**F-BIL-361 Kartenliste/Grid/Markieren/Zählen/Löschen offener Karten** (`listAction`, `gridAction`, `markAllAction`, `markAction`, `countCardsAction`, `deleteOpenCardsAction`, `getRoomsAction`): `s_card.php:62-531`.
**F-BIL-362 Karten anlegen/kopieren/ändern/löschen, Kartenerzeugung für Reservierung** (`addAction`, `copyAction`, `saveAction`, `deleteAction`, `generateCards($onlyNewOnes, $ident, $wciRoom, $wciBed)`, `insertCard/updateCard/deleteCard`, `idCounter`): erzeugt Karten je Zimmer oder Bett der Reservierung (Gäste-Geschlecht `calculateSexes`, Abreise `checkDeparture`, Fehlercodes 100-125: keine Verbindung, Encoder-Timeout, Zimmer nicht gefunden, ungültige Zeichen/Abreise/Nummer, Antwort unbekannt, Encoder nicht bereit). Quelle `s_card.php:531-1020`; `wciCard()` 4098 für Online-Check-in-Karten.
**F-BIL-363 Karte vorbereiten (`loadCardAction`: Warnung bei bereits ausgegebener Karte (Code `card_warn`=Y), Sperre Karten für künftige Anreise außer Einstellung `cardfuture=Y` oder Hotelkonfig `cardsForFutureDates` (Hoteltag-Offset Default 18000 s), Display-Text `msgbox51/511` "INSERT CARD") und ausgeben (`issueCardAction`: setzt ISSUED, Zonenstring, Zimmer aus `s_room.CARD_ROOM` oder erste 6 Zeichen, Dispatch dynamisch `issueCard<System>`/`poll<System>`)**: Treiber je Schlosssystem (jeweils `init*`, `issueCard*`, `poll*`): Assa Abloy (auch `pollReadAssaabloy`/`readCardAssaabloy` für Karte lesen), Dormakaba (v1+v2), EVVA (v1+v2, `readCardEVVA`), Dialock, Hotek, GoKi (`goKiGenerate/goKiGet`), Messerschmitt (REST mit Token), Timelox, Vingcard, Vostio (Cloud-API, Token + Access-Profile + Status-Polling), Omnitec (Lock-ID/Raumliste, Token, Zeitzone `dbDateToISOStringUTC` Europe/Berlin), "ASSD"-eigene Schnittstelle (`initAssd/issueCardAssd`). Anbindung über React-Socket/Encoder-Server oder HTTP-Cloud-APIs je Hersteller. Quelle `s_card.php:1021-3960`.
**F-BIL-364 Protokollierung Kartenausgabe** (`userLogCardIssuedAction`, `s_card.php:4246`) und Hilfen (`zoneStr`, `str2hexstr`, `getRoomBedCount`, `generateError`).
- Tiefe Analyse der Herstellertreiber **nicht erfolgt** (siehe Abschnitt "Nicht im Detail analysiert"); Zuordnung Neubau: eigene Domäne "Schlosssysteme/Zimmerkarten" (Roadmap prüfen), nicht Abrechnung.

## 3. Daten

### 3.1 Tabellen
| Tabelle / Feld | Bedeutung | Auffälligkeiten |
|---|---|---|
| `s_cc` | Kartenjournal (jede erfolgreiche Karten-/Token-Transaktion). PKEY, ORG/FIRM/IDENT, JNUMBER, GUEST, JOURNAL/JOURNALNO/JOURNALPNO (Schlüssel der Rechnung `s_jhead`), JINVNO, JPOSNO, JDAYNO, `CCINST` (Institut-Kürzel: VISA, MASTER, AMEX, DINERS, JCB, EC, DEBIT, VPAY, GK, MAESTR, STRIPE, `*NONE`), `CCVCX` (Schnittstelle: ''=Terminal, '2'=Datatrans, '3'=Stripe), `AMOUNT` decimal, CURRENCY, `CCTRANSR` (Transaktionsart, bei Terminal die Belegnummer!), `CCTERM`, REG, `CCDETAIL1` (semikolongetrennt), `CCDETAIL2` (Rohantwort), `CARDLAST4`, `CCAID`, `CCTIME` (hhmmss), `CCDATE` (mmdd), `NOREUSE`, USER, CDATE, WDATE (UTC) | Spalte `CCTRANSR` doppelt belegt (Typkürzel ODER Belegnummer); Datums-/Zeitfelder als Strings ohne Jahr; Verknüpfung zur Rechnung nur über JournalKey; Token-/Check-Zeilen haben kein Journal (`JINVNO` leer) – Unterscheidung "Abrechnungstransaktion" ausschließlich über `JINVNO <> ''`; Index `ident`, `jinvno`, `CARDLAST4`; alte Zeilen aus PMS2 mit anderen Rohformaten (`OK\r\n`-Präfix wurde per Migration bereinigt); Spalten `CCDETAIL1/2` werden bei Pseudonymisierung (Testkopien) geleert |
| `s_voucher` | Gutscheintransaktionen (F-BIL-334) | `ERROR_CODE` varchar(25) vs. Konstante "max 30" im Code; `VOUCHER_CODE` Klartext; `CDATE` Default `0000-00-00` |
| `s_jhead` (Zahlungsteil) | `JPTYPE1..4` (Zahlart-Artikel), `JPAMOUNT1..4`, `JPDETAILS1..3` (Gutschein `code|active|...`), `AMOUNT`, `EAMOUNT` (Hauswährung), `CURRENCY`, `JSTATE` (leer offen, 2 abgerechnet), `TRANSACT` (35 = Zahlungsbeleg Online-Anzahlung/Gegenbuchung), `JMATCH` | Zahlart ist **Artikel**; Slots fest 4, davon 4 = offener Posten |
| `s_journal` | Buchungszeilen; Zahlung = `JTYPE='P'`, `ACCOUNT_J`, `ACCOUNT_C`, `EROUND` (Rundung) | Kontenlogik über Festbreiten-Codeeinträge |
| `s_reser` | `PINAD` (Anzahlung), `PINADC` (Währung), **`PINADI` (Datatrans-Token + Ablauf als Text "<token> MMYY")**, `CREDITOPEN/CREDITC/CREDITDUE`, `REG` | Token in einem Freitextfeld der Reservierung (kein PCI-Datenfeld, aber Karte "on file"); `PINADI` auch Steuer-Flag für UI |
| `s_reser_pr` | Offene Posten (aus Gastro-Anbindungen: `LOCKED=Y`, `BILLIT=42`, `INFO` Belegref (char 40), `ARTD1` (char 30), `JDAYNO` (G+saleId)) | Dublettenerkennung über Freitextfelder `INFO`/`JDAYNO` |
| `pmsgf_log` | Gastrofix-Requestlog (WDATE, RQTYPE, INI, REQUEST, RESPONSE, SEC) | Request/Response im Klartext (enthält clientkey in REQUEST) |
| `s_card` | Türkarten (COUNTER, ORG/FIRM/IDENT, ROOM, BED, ARRIVAL, DEPARTURE, ZONE*, ISSUED ...) | nur Kurzanalyse |
| `s_article` | Zahlart-Artikel: `ACCOUNT_J` (`*reader`, `*reader2`, `*reader3`, `*auth`, sonst Kontonr.), `PTYPE` (0 = Bar), `U_PAY` (Mindest-Benutzerstufe), `ARGR3` (IT-Zahlartkennung), `VAT` | magische Strings in Kontenfeld |
| `s_internet` | `IN_HOUSE`, `IN_SERVER`, `IS_RESER`, `IN_COUNT` für Paylink/Webbuchung | |

### 3.2 Codetabelle (`c_code`, Felder zur Zahlungskonfiguration, alles Festformat in `CONTROL`)
`posd` (POS-Daten: Byte 112 Terminal-Port, 114-119 Kennwort), `ccinst/ccinst2/ccinst3` (Institut -> Konto, `*NONE`), `cc_conf4`, `cc_conf4w`, `cc_conf4h`, `cc_conf4j`, `cc_conf4p`, `cc_conf4r2` (Datatrans), `stripedflt`, `stripepkey`, `stripeskey`, `stripecfg`, `pci_proxy` (Stripe), `adyen_key/adyen_url/adyen_pos`, `payone/payone_pw/payone_trm`, `secpos2` (OPI), `easyzvt`, `ccredit/ccreditpw`, `e_guma` (`ptype1..3`, `prod*`), `vouch_info`, `atransact` (Konten/Soll-Haben/USt für Zahlungsbuchung), `payprov` (Zahlungsprovider -> Gegenkonto), `is_reser` (Online-Zahlung: CONTROL-Positionen 1-2 atransact, 3 paid-Flag, 4-5 atransact bei Storno, 16-17 Regcode), `account` (Konto-Stamm: Byte 34 Zahlungskonto-Flag 'P', 78-79 USt), `in_msg` (PF/PL: Meldungen), `pmsgf` (`clientKey`, `article`), `vectron` (`article`, `currency`), `vectronkey` (API-Keys der Brücke), `hotapi_api`, `card_*`. Einstellungen (`CSettings`): `voucher` (Y/N), `currency`, `cardfuture`, `paytok_url` (Default). Labels: `m_ccweb4` msg03-21, `s_voucher` msgbox02-11, `s_cc`-Spaltenlabels.

### 3.3 Status-/Code-Werte
- `CardTransaction` Modi: 1-6 Datatrans, 10-12 Terminal, 20-22 Stripe (siehe F-BIL-347); `CCTRANSR`: `Sale`, `A->S`, `Tokn`, `TkCh`, `Void`, `Rfnd`, `Web`, `Stor`, Belegnummer.
- Voucher `TRANSACTION_TYPE`: `PAY`, `PAY_CANCEL`, `CHARGE`, `CHARGE_CANCEL`, `ACTIVATE`, `DEACTIVATE`.
- Vectron `ErrorCode`: 0 ok, 1 fachlich, 999 intern. Gastrofix `status` ok/failed, `err code 103.10`.
- Rechnungsflags: `JSTATE` ''/2/(3?), `setBilled('O')`, `BILLIT=42` (= Gastro-Importposten).

## 4. Schnittstellen / Jobs

| Schnittstelle | Richtung | Protokoll | Auth | Datei |
|---|---|---|---|---|
| Datatrans | PMS->Provider + Browser-Redirect zurück | HTTPS JSON (Basic) / XML (alt) / Redirect-Formular mit HMAC-SHA256-Signatur | Merchant-ID+Passwort, HMAC | `lib/payment/datatrans/*` |
| Stripe | PMS->Stripe SDK; Stripe.js im Browser; Terminal-Reader | Stripe PHP SDK (API 2022-11-15) | Secret Key je Account | `lib/payment/stripe/*` |
| Datatrans PCI-Proxy | PMS->Proxy->Stripe | HTTPS Form + Header `pci-proxy-api-key` | API-Key + Merchant-ID | `StripeApi::createTokenViaPciProxy` |
| Adyen Terminal API | PMS->Adyen Cloud | HTTPS JSON (async + TransactionStatus) | API-Key | `lib/payment/adyen/*` |
| PAYONE Cloud Connector | PMS->Gustaffo | HTTPS JSON | API-Key + Secret (Header) | `lib/payment/payone/*` |
| OPI / EasyZVT / CCredit | PMS->lokaler Node-Dienst->Terminal | HTTP (unverschlüsselt, LAN), Query-/Form-Parameter | OPI/EasyZVT: keine; CCredit: apiUser/apiPassword in Query | `lib/payment/opi|easyZvt|ccredit/*` |
| e-guma | PMS->`https://api.e-guma.ch/v1` | HTTPS REST JSON, **API-Key als Query-Parameter** | API-Key je Zahlart | `lib/payment/voucher/eGuma/*` |
| Gastrofix | Kasse->PMS | HTTP-POST XML (`api.php` Action gastrofix) | clientkey | `lib/gastrofix/*` |
| Vectron VGPMS | Kasse->TCP-Brücke->PMS | JSON über HTTP (`api.php` Action vectron), Brücke `external/vectron` | `X-Api-Key` (Code `vectronkey`) | `lib/vectron/*` |
| Gastronovi/Hotapi | PMS->`https://hotapi.io/api/v1` (Cron) | REST JSON | API-Key (`hotapi_api`) | `GastronoviSyncController`, `lib/hotapi/*` |
| Zahlungslink (WCI) | Gast-Browser -> externe WCI-Zahlungsseite (nicht im Repo); Rückfluss als Online-Zahlung per Import | HTTPS, verschlüsseltes Token | AES-128-CTR-Token | `lib/paytoken.php`, `controllers/m_internet.php` |
| Alarm-Mails | PMS->Mail an Entwickler | `ProductionAlertMailService` (`sendMailToAndreas`, `sendMailToAlexSteinhoff`) | - | `CardTransactionService`, `AdyenTerminalApi` |
Cron/Jobs: Gastronovi-Sync (`syncCheckinsAction`, `collectSalesAction` – Takt im Repo nicht ersichtlich), Online-Zahlungsimport läuft mit dem Webbuchungsimport (`m_internet`). Logs: `logs/datatrans-*.log`, `stripe_*`, `adyen_*`, `payone_*`, `e_guma_*`, `opi-debug-<org><firm>.log`, `easyzvt-debug-*`, `vectron.log`, `risauto.log`.

## 5. Schwächen / Fehler im Altsystem

**Sicherheit / PCI**
1. **Zugangsdaten im Klartext in der Datenbank** (`c_code.CONTROL`): Stripe Secret Keys, Datatrans Passwort/HMAC/Sign, Adyen/PAYONE/CCredit/OPI-Parameter, e-guma-API-Keys, Gastrofix `clientKey`, Vectron-API-Keys, Hotapi-Key. Zugriff über Codepflege-Masken (Rechte unklar). Neubau: Secrets in verschlüsseltem Store/ENV, nie in Nutzdaten-Tabellen/Logs/Exports.
2. **Hartcodierter Schlüssel** für den Paylink-Token (`lib/cryptor.php`, AES-128-CTR ohne MAC/Authentifizierung, Passwort-String im Quelltext, SHA-256 als KDF). CTR ohne Integritätsschutz -> Token manipulierbar (Bitflips ändern z. B. Betrag/Währung im Klartext-Feldformat `|`-getrennt); die Prüfung "13 Felder + WCIEXT" ist schwach. Neubau: signierte (HMAC) oder besser serverseitig gespeicherte Zufallstoken (Betrag/Ablauf in DB, Token nur ID), Einmalverwendung, Ablaufprüfung serverseitig (aktuell steht `expiry` nur im Token).
3. **Datatrans-Redirect-Callback ohne Verifikation**: `datatransRedirectAction` vertraut POST-Parameter `status=success` (kein Abgleich der Signatur/kein Status-Request zum Provider). Wer mit gültiger Sitzung den Callback selbst aufruft, kann eine Zahlung als erfolgreich markieren. Neubau: serverseitige Statusabfrage/Webhook mit Signaturprüfung vor Verbuchung.
4. **API-Schlüssel im URL-Query (e-guma) und im Debug-Log**: `ProductionEGumaRequestService::getUrl` hängt `?apikey=` an, loggt aber die komplette URL ("GET request: $url") -> Schlüssel in Logdateien. Ebenso loggt `PayoneApi` Request-Body, `DatatransJsonApi` loggt Requests inkl. Kartendaten falls PLAIN (nicht verwendet), `EasyZvtApi` loggt Parameter inkl. Lizenz.
5. **Kartennummern/Token im Klartext persistiert**: `s_cc.CCDETAIL2` enthält die komplette Provider-Rohantwort (Datatrans `aliasCC` = wiederverwendbares Zahlungstoken, `maskedCC`, `expiry`); `PINADI` enthält Token + Ablauf (Card-on-file ohne Zustimmungs-/Zweckbindungsfeld, ohne Löschkonzept). Kartennummer maskiert, aber `CardData`/`createToken` im Code erlaubt Übergabe von PAN+CVC (toter Pfad, im Neubau nicht übernehmen, PCI SAQ-D vermeiden). `s_voucher.VOUCHER_CODE` Klartext (Geldwert-Code).
6. **SQL-Injection**: `getRecordsForReservation`, `getRefundableDatatransTransactions`, `getIssuersForHouse` bauen SQL per String-Konkatenation aus ReservationKey/FirmKey (stammen aus POST/GET: `org`, `firm`, `ident`); `Vectron::findCheckedInReservationsByRoom` konkateniert `roomNo` aus der Kassennachricht; `m_internet` Artikelabfrage per String. Neubau: nur parametrisierte Queries/Eloquent.
7. Kassenschnittstellen: Gastrofix `clientkey`-Vergleich nicht konstantzeitig und im `pmsgf_log` im Klartext protokolliert; keine Mandantenbindung des Keys (Hausauswahl über URL/Parameter).
8. Rücksprung-URL aus `HTTP_HOST`/`HTTP_X_FORWARDED_HOST` gebaut (Host-Header-Injection -> Redirect-/Callback-URL manipulierbar); Sonderregel nach Domain-Teilstring (`assd.com`, `yha`).
9. Hartcodierte Sonderregeln für Mandanten (`org == 'YHA'` + Benutzername-Präfix `CC` darf neue Karte erfassen; `A&O`/`SOK` Zählerlogik in m_internet; Alarmmail-Empfänger fest im Code).
10. Node-Bridges (OPI/EasyZVT/CCredit) per unverschlüsseltem HTTP; CCredit sendet `apiPassword` im Query-String.

**Fachliche/technische Fehler und Altlasten**
11. **Mehrstufige Bezahlung ohne echte Transaktionsklammer**: Gutschein -> Karte -> Rechnung sind getrennte externe Aktionen mit "Best Effort"-Rückabwicklung; Fehler beim Reversal werden nur geloggt (`logUnnoticedVoucherReversalFailure`). Kartenzahlung erfolgreich + Rechnungsspeicherung fehlgeschlagen kann Geld ohne Beleg hinterlassen. Neubau: Zahlungs-Intents/Outbox, Idempotenzschlüssel, Abgleichjob mit dem Acquirer.
12. Laufende Kartentransaktionen leben nur in einem Session-Cache (`CardTransactionStore`, Zähler 1,2,3..., geht bei Session-Verlust/Wechsel des Webservers verloren, Kollision bei mehreren Tabs im selben Session-Objekt).
13. Zahlart-Logik über **Magic Strings im Artikelkonto** (`*reader`, `*reader2`, `*reader3`, `*auth`) und Festbreiten-Positionen in `CONTROL` (z. B. posd Byte 112/114, atransact Byte 20/30/40/52, is_reser Byte 1-6/16). Nicht dokumentiert, nicht validierbar.
14. **Nur eine Kartenart je Rechnung**, max. 3 Gutscheinzahlungen (Slots 1-3), Slot 4 ist Kredit; Teilzahlungen mit mehreren Karten unmöglich.
15. Transaktionsart in `CCTRANSR` doppelt genutzt (Typ oder Belegnr.), `CCDETAIL1` semikolongetrennt ohne Maskierung (Feldwerte mit `;` brechen das Format), Datum/Zeit in zwei Strings ohne Jahr (`CCDATE` mmdd).
16. Suche in `s_cc` per Datum vergleicht `WDATE` (UTC) – Kommentar im Code: "since the date is compared with datetimes in UTC, it is rarely useful" (Freitextdatum falsch um Zeitzone).
17. Dublettenschutz uneinheitlich: Vectron (INFO + Vorzeichen), Hotapi (JDAYNO), **Gastrofix keiner** -> doppelte Anfrage = doppelte Belastung des Zimmers.
18. Vectron: PLU-/Departmentdetails werden verworfen (nur `Total`), Trinkgeld/Rabatte/Voucher/Medias nicht gebucht; Storno ohne Bezug zum Originalposten (nur Gegenposten); `RoomsLookupList` Gastrofix nur Exaktsuche.
19. Fehlermeldungstext-Erkennung bei e-guma über deutsche/englische Fließtexte (fragil bei API-Änderung).
20. Provider-Wahl implizit über "konfiguriert" (Reihenfolge Payone > Adyen > Stripe-Terminal > CCredit > OPI > EasyZVT); Fehlkonfiguration (zwei Provider) schaltet unbemerkt um. Kommentar im Code: "confusing and hard to maintain, should not be used anymore".
21. PAYONE: Kommentar "ASSUMPTION to confirm" (Terminalmodus nie vom Anbieter bestätigt); Adyen/Payone ohne Negativbetrag-Unterstützung (Erstattung nur als Reversal).
22. Stripe-API-Version `2022-11-15` fix, Legacy-`charges->create`/`source`-Token, Customer wird pro Zahlung neu erzeugt (Customer-Müll bei Stripe).
23. Debug-/Altcode: `CardData` (PAN/CVC) ungenutzt; Legacy-`stripeIntentId`-Feld "nach Übergang entfernen"; `paymentTypeNames` im Voucher-Config-Endpoint "entfernen nach 2025-08-01"; `RoomsGetList` Gastrofix tot; `LoadCard/BalanceCheck` (Vectron) deaktiviert; Datatrans XML-API neben JSON-API; Legacy-Token (`isLegacyToken`, Länge != 32).
24. Zeitzonen/Zeit: Paylink-Ablauf basiert auf lokalem Datum + 1 Tag + n; `CCDATE`/`CCTIME` UTC für Web, Terminalzeit (lokal?) für Terminal gemischt.
25. Alarm-Mail-Empfänger Personen im Code hartkodiert (`sendMailToAndreas`, `sendMailToAlexSteinhoff`).

## 6. Empfehlung Neubau

**Fachliche Zuschnitte (Laravel 13 / Filament 5 / Livewire 4)**
- **Payment-Domain** (Bounded Context): `PaymentMethod` (Zahlart, ersetzt Magic-String-Artikel; Eigenschaft `channel`: cash | card_terminal | card_online | voucher | credit/open_item | bank), `PaymentIntent`/`PaymentTransaction` (eine Zeile je externem Vorgang: Status `pending|authorized|captured|failed|cancelled|reversed`, Betrag integer cents + ISO-Währung, `provider`, `provider_reference`, Idempotenzschlüssel, Beziehung zur Rechnung/Reservierung), `PaymentRefund`, `StoredPaymentMethod` (Card-on-file: nur Provider-Token + Brand + last4 + Ablauf + Einwilligung/Zweck/`revoked_at`; ersetzt `PINADI`/`NOREUSE`), `PaymentLink` (Zahlungslink: ID + Betrag + Ablauf + Status + Einmalverwendung), `Voucher`/`VoucherTransaction` (e-guma als Provider, Interne Gutscheine optional), `PosCharge` (Gastro-Posten).
- **Provider-Adapter** hinter einem Interface `PaymentGateway`/`TerminalGateway` (authorize/capture/cancel/refund/status/poll) – Treiber: Stripe (Online + Terminal), Datatrans (nur falls Bestandskarten/Token migriert werden müssen), Adyen, PAYONE; OPI/EasyZVT/CCredit nur auf ausdrücklichen Bedarf (je Kundenhaus klären, Roadmap: eigene Phase/Out-of-Scope). Einheitlicher Ergebnisobjekt-Typ (entspricht `CardTransactionDetails`), Auswahl **explizit per Konfiguration je Haus/Arbeitsplatz** (nicht per Reihenfolge).
- **Asynchrone Kartenzahlung** per Laravel-Jobs/Polling (Livewire `wire:poll`) bzw. Webhooks statt Session-Cache; Zustand in DB; Abbruch/Timeout/Abgleich-Job ("Reconciliation": offene `pending` Transaktionen beim Acquirer nachfragen).
- **Gutschein-Service** mit Intent-Modell (Payment/Charge/Activation + Cancel-Intents) und deterministischer Rückabwicklung (Reihenfolge, Spezialfall freier Betrag) übernehmen – dieses Teil-Design ist sauber; Rückabwicklung in Queue mit Retry statt "nur loggen".
- **POS-Anbindungen** als eine Schnittstelle `PosChargeIngestion` (Gastrofix, Vectron, Gastronovi): Eingang authentifiziert (pro Haus Token, gehasht gespeichert), Idempotenz über (Quelle, externe Beleg-ID), Posten als Folio-Position (nicht Freitext-INFO), vollständiges Request-Log; Gästesuche (`RoomsLookupList`/Vectron Information) als Query-Service. Vectron: PLU/Department-Details und Storno-Referenz speichern, falls Kunde sie braucht.
- **Zahlungsjournal** (statt `s_cc`): Filament-Resource mit denselben Suchfeldern (POS, Aussteller, Betrag, Rechnungsnr, Schnittstelle, last4, Reg, Typ, Datum) – Datum in Hauszeitzone.
- **Secrets**: nur ENV/verschlüsselter Settings-Store (`encrypted` Cast), pro Haus; keine Weitergabe in Logs; Log-Redaction.
- **Zahlungs-Slots**: statt 4 feste Spalten `payments`-Tabelle (n Zahlungen je Rechnung, Summenprüfung `sum(payments) == total`), mehrere Karten/Gutscheine erlauben; "offener Posten" als eigener Zahlungstyp (`credit`) mit Fälligkeitsdatum; Anzahlung als `Deposit` (Betrag, Währung, Quelle, verrechnet auf Rechnung) statt `PINAD`-Summenfeld.
- **Auth-Zwischenbuchung (`*auth`)**: als echte Pre-Authorization (Auth + später Capture/Release) abbilden; bisher nur Zahlung + Gegenbuchung.
- **Webhook/Callback-Sicherheit**: Signaturprüfung, serverseitige Statusabfrage, Hostname aus Config (nicht Request).

**Was weglassen/zusammenfassen**: PAN/CVC-Pfad (`CardData`), XML-API Datatrans, Legacy-Token-Sonderfälle (nur falls Altkarten migriert werden), `LoadCard/BalanceCheck`, `RoomsGetList`, YHA-Sonderregel (als Berechtigung "Karte neu erfassen" abbilden), hartcodierte Mail-Empfänger (konfigurierbare Alert-Empfänger), `Cryptor` (ersetzen), Schlüsselkarten (`s_card`) aus diesem Bereich herauslösen.

**Roadmap-Zuordnung** (ROADMAP.md hat 11 Phasen; Zuordnung bitte beim Zusammenführen prüfen): Zahlungsdomäne + Rechnungsstellung/Folio -> Phase Abrechnung; Online-/Paylink-Zahlung -> Phase Online-Buchung/WCI; POS-Ingestion -> Schnittstellen-Phase; Gutscheine -> Abrechnung (Folgephase); Türkarten -> Zimmer/Betrieb-Phase (eigene Integrationsphase).

## 7. Offene Fragen an Alex

1. Welche Zahlungsprovider sind in Produktion tatsächlich aktiv (Datatrans, Stripe online/Terminal, Adyen, PAYONE, OPI, EasyZVT, CCredit)? Welche Häuser nutzen welche? (Ziel: Neubau-Treiber auf Aktive beschränken.)
2. Werden Datatrans-Token (`PINADI`) noch aktiv für Folgebelastungen genutzt oder nur noch zur Migration nach Stripe? Wie viele Bestandskarten mit Token sind aktiv (Migration der Aliase nötig)?
3. Wie lange dürfen Kartentoken/Rohantworten aufbewahrt werden (DSGVO/PCI), gibt es ein Löschkonzept? Einwilligung des Gastes für Card-on-file/No-Show dokumentiert?
4. Brauchen wir mehrere Kartenzahlungen oder Karte+Gutschein in einer Rechnung (heute: eine Kartenart, bis zu 3 Gutscheine)? Teilzahlungen (Split) mit mehreren Karten?
5. Ist die Vor-Autorisierung (`*auth`) noch in Gebrauch (heute Zahlung + Gegenbuchung)? Sollen echte Pre-Auth/Capture-Flows (Hotel-Kaution) kommen?
6. Gutscheine: Nur e-guma (CH) oder auch interne Gutscheine/Geschenkkarten? Welche Häuser nutzen `info_only`? Müssen Ablaufdatum/Restwert im Beleg erscheinen (heute `VoucherReportHelper`)?
7. Zahlungslink: Wo läuft die WCI-Zahlungsseite (`/wci/pay/<token>`)? Gehört sie zum Neubau-Scope? Soll der Link mehrfach nutzbar sein, Teilbeträge, Erinnerung/Storno?
8. Vectron: Wird LoadCard/BalanceCheck (Gästekonto/Guthabenkarte) gewünscht ("auf Wunsch deaktiviert")? Sollen PLU-Details auf der Rechnung erscheinen? Wie viele Häuser nutzen Vectron/Gastrofix/Gastronovi?
9. Gastrofix: Ist doppelte Zustellung je vorgekommen (keine Dublettenprüfung)? Gibt es eine Rechnungsstorno-Funktion der Kasse, die das PMS bedienen muss?
10. Fiskal/TSE: Wie sind Kartenzahlung und TSE-/Fiskalprozess zu verzahnen (heute Prüfung "TSE alive" vor Kartenzahlung für DE/IT/PL)? Ist AT/DE/IT/PL im Neubau-Scope (Teile liegen in mod_bill, nicht in diesem Teil analysiert)?
11. Terminal-Belegnummer `CCTRANSR` und `CCTERM` werden für Abstimmung benutzt: Welche Auswertungen/Exporte (Kreditkartenabstimmung, SAP-Export 00537) hängen an `s_cc`/`s_voucher`-Spalten?
12. YHA-Sonderregel (nur Benutzer mit Präfix `CC` dürfen neue Karte erfassen): weiterhin gültig? Weitere hausspezifische Regeln?
13. Währungen: Welche Fremdwährungszahlungen gibt es real (Rundungsregel `EROUND`, `PINADC`)? Provider-Währung muss exakt Hauswährung sein (Prüfung 3 Zeichen) – reicht das?
14. Stripe: Mehrere Accounts je Haus (`stripepkey/stripeskey` je Account-ID) oder immer Default-Account? MOTO-Einstellungen (`motoNewCard`, `motoDatatrans`) rechtlich geklärt?
15. Türkarten (`s_card`) und Gäste-Check-in-Karten: welche Schlosssysteme sind aktiv, wer analysiert diesen Bereich (hier nur Kurzkatalog)?

## Nicht im Detail analysiert

- `controllers/s_card.php` (4266 Z.): nur Funktionsliste, `loadCardAction`/`issueCardAction`-Anfang und Konfiguration gelesen; **alle Herstellertreiber** (Assa Abloy, Dormakaba/2, EVVA/2, Vingcard, Vostio, Omnitec, Hotek, Dialock, GoKi, Messerschmitt, Timelox, ASSD) und `generateCards`, `wciCard`, `views/s_card/list.phtml`, `models/mysql/mysql_s_cardmodel.php`, JS der Maske.
- `lib/payment/datatrans/DatatransXmlApi.php`, `DatatransXmlResponse`, `DatatransJsonResponse`, `DatatransExternalPaymentSuccessResponse` (Parsing der Rohantworten), `lib/payment/opi/OpiResponse.php` (XML-Parsing Detail), `easyZvt/EasyZvtResponse`, `ccredit/CCreditResponse`, `payone/PayoneResponse`, `stripe/StripeApi.php` Zeilen 184-583 (Terminal-Polling Details), `AdyenTerminalApiRequestService`.
- `models/mod_bill.php` (3865 Z.): nur Karten-/Gutschein-/Anzahlungsteile; Rechnungslogik allgemein (TSE, AT/IT/PL-Fiskal, Splits, Kassenstorno-Details `cashCancellation`, `createSplitRecords`) gehört in den Bereich Rechnung/Fiskal.
- `controllers/m_internet.php` (Online-Buchungsimport) nur Zahlungsteile (`createPayment`, `prepaymentChecks`, `preCancelationChecks`, `createExtraPayments` Anfang).
- `lib/hotapi/*` außer `HotapiSalesCollector`/`HotapiConfig`; `Hotapi.php`, `HotapiSaleApiMapper`, `HotapiCheckinSyncer`.
- `external/vectron/vectronserver.cjs` (Brückendienst) – nicht im Code-Export.
- `lib/vectron/VgpmsDiscount`, `VgpmsHandlerInterface`, `AbstractVgpmsHandler`, `VgpmsInformationMessage` Details; `LoadCard/BalanceCheck/AccessLevelCheck`-Handler.
- `a_mails.php:790` (Paylink in Mailvorlage), `lib/mail/actions/EventVoucherMailDataAction.php`, `lib/schedule/EventVoucherReportData.php` (Event-Voucher, anderes Thema), `lib/export/sap/sapExport00537.php` (nutzt Voucher/Karten), Abrechnungsberichte/Kreditkartenreports (`r_invoice`, `a_reports`), Tests unter `tests/**` (nur als Hinweis gelesen: umfangreiche Testsuiten für s_cc, voucher, paytoken, gastrofix, m_ccweb4t vorhanden).
- `roommatik.php`, `a_pmsr.php` (Selbst-Check-in-Automat) – Zahlungsbezug nicht geprüft (Auftrag: nur falls Zahlung).
