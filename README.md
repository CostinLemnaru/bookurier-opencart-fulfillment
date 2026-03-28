# Modul Bookurier Fulfillment pentru OpenCart

Modulul `bookurierfulfillment` conecteaza magazinul OpenCart la Romania-Fulfillment pentru:

- trimitere comenzi catre Romania-Fulfillment,
- sincronizare stoc din Romania-Fulfillment in OpenCart,
- trimitere URL factura catre Romania-Fulfillment,
- sincronizare status comenzi Romania-Fulfillment -> OpenCart.

Compatibilitate:

- OpenCart `3.0.5.x`
- OpenCart `4.1.x`

## Download last version

- OpenCart 4:
  [bookurierfulfillment.ocmod.zip](https://github.com/CostinLemnaru/bookurier-opencart-fulfillment/releases/download/v0.1.0/bookurierfulfillment.ocmod.zip)
- OpenCart 3:
  [bookurier-opencart-fulfillment-oc3-v0.1.0.ocmod.zip](https://github.com/CostinLemnaru/bookurier-opencart-fulfillment/releases/download/v0.1.0/bookurier-opencart-fulfillment-oc3-v0.1.0.ocmod.zip)

## Functionalitati

- Trimite comenzi catre Romania-Fulfillment.
- Sincronizeaza stocul din Romania-Fulfillment in OpenCart.
- Trimite factura catre Romania-Fulfillment.
- Sincronizeaza statusul comenzilor deja trimise in Romania-Fulfillment inapoi in OpenCart, pe baza unei mapari configurabile.
- Ofera actiuni manuale in pagina de configurare:
  - `Run order sync now`
  - `Run inventory sync now`
  - `Run status sync now`
- Ofera actiune manuala direct pe comanda, in pagina comenzii din admin:
  - `Sync with Romania-Fulfillment` (trimite comanda daca nu e trimisa, sau face status sync daca este deja trimisa).

## 1. Instalare

Pachetele de release sunt:

- OpenCart 4 installer: `bookurierfulfillment.ocmod.zip`
- OpenCart 3 installer: `bookurier-opencart-fulfillment-oc3-vX.Y.Z.ocmod.zip`

### OpenCart 4

1. Mergi in `Marketplace > Installer`.
2. Uploadeaza `bookurierfulfillment.ocmod.zip`.
3. Mergi in `Extensions > Extensions > Modules`.
4. Cauta `Bookurier Fulfillment` si apasa `Install`.

### OpenCart 3

1. Mergi in `Extensions > Installer`.
2. Uploadeaza `bookurier-opencart-fulfillment-oc3-vX.Y.Z.ocmod.zip`.
3. Mergi in `Extensions > Extensions > Modules`.
4. Cauta `Bookurier Fulfillment` si apasa `Install`.

## 2. Configurare rapida

Mergi la `Extensions > Extensions > Modules > Bookurier Fulfillment > Edit`.

Completeaza:

- `API User ID`
- `API Password`

Setari comenzi:

- `Auto-sync orders` = Yes/No
- `Send order when status is` = statusurile la care comanda este trimisa automat catre Romania-Fulfillment

Setari stoc:

- `Update stock from fulfillment` = Yes/No

Setari status comenzi:

- `Status Mapping` = maparea statusurilor din Romania-Fulfillment la statusuri OpenCart existente:
  - `In preparation`
  - `In delivery`
  - `Delivery issue`
  - `Delivered`
  - `Canceled`
  - `Returned`

Actiuni manuale:

- `Run order sync now` = trimite comenzile catre Romania-Fulfillment
- `Run inventory sync now` = actualizeaza stocul din Romania-Fulfillment
- `Run status sync now` = actualizeaza statusurile comenzilor deja trimise

## 3. Produse si stoc

- Modulul NU creeaza produse noi in OpenCart.
- Maparea produselor se face dupa barcode-ul din Romania-Fulfillment catre EAN-ul produsului din OpenCart.
- In OpenCart 4 se poate folosi campul `Product Code > EAN`;
- Daca un produs din Romania-Fulfillment nu are corespondent dupa EAN, stocul lui nu se actualizeaza.
- Cantitatea pentru vanzare este actualizata din datele primite de la Romania-Fulfillment.

## 4. Comenzi

- Cand o comanda intra intr-un status selectat la `Send order when status is`, modulul o pune in coada pentru Romania-Fulfillment.
- Comenzile pot fi trimise si manual din configurarea modulului, prin `Run order sync now`.
- In pagina comenzii din admin exista tab-ul `Fulfillment` cu butonul `Sync with Romania-Fulfillment`, care trimite comanda sau preia statusul daca a fost deja trimisa.

## 5. Factura

- Daca factura exista deja la momentul trimiterii comenzii, se trimite direct impreuna cu comanda catre Romania-Fulfillment.
- Daca factura nu exista atunci, comanda se trimite, iar factura va fi transmisa ulterior.
- Cand factura este creata ulterior in OpenCart, modulul o trimite automat.
- In OpenCart, factura se genereaza din pagina comenzii prin butonul `Generate Invoice No.`.

## 6. Status sync comenzi

- Sync-ul de status verifica comenzile deja trimise in Romania-Fulfillment.
- Daca un status nu are mapare setata, comanda nu este modificata.

## 7. Cron

URL-urile de cron sunt afisate in pagina de configurare a modulului:

- `Cron URL - all`
- `Cron URL - orders`
- `Cron URL - inventory`
- `Cron URL - statuses`

Aceste rute sunt publice si folosesc token-ul generat de modul.

Setare recomandata: cron la fiecare 5 minute pentru URL-ul `all`.

1. Ruleaza in server:

```bash
crontab -e
```

2. Adauga o linie similara, folosind URL-ul afisat in modul:

```bash
*/5 * * * * /usr/bin/curl -fsS "https://domeniul-tau/index.php?route=...&token=...&task=all" >/dev/null 2>&1
```

Modulul aplica intern intervalele din setari (`Order sync interval`, `Inventory sync interval`, `Status sync interval`) si executa doar task-urile active si due.

## Requirements / Prerequisites

- OpenCart `3.0.5.x` sau `4.1.x`
- extensia PHP `cURL`
- credentiale Romania-Fulfillment valide (`API User ID`, `API Password`)
- produsele trebuie sa aiba EAN corect pentru mapare de stoc
- serverul magazinului trebuie sa permita conexiuni HTTPS outbound catre API-ul Romania-Fulfillment
