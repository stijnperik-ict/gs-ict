# Changelog

## 0.8.0 – Login Security & IP Blocking
- Optionele tijdelijke IP-blokkades, handmatige IPv4/IPv6-blocklist en allowlist.
- Waarschuwingen bij mislukte logins per account en site; geen automatische accountlockout.
- Optionele XML-RPC-authenticatiebeperking en server-side Turnstile op wp-login.php.
- IP blokkeren vanuit auditlog, IP vrijgeven en loginbron registreren.
- Noodstop via GS_ICT_DISABLE_LOGIN_SECURITY. Nieuwe blokkeerfuncties standaard uit.

## 0.7.0 – Extra code
- Nieuw GS ICT-tabblad Extra code toegevoegd.
- Meerdere snippets voor CSS, JavaScript en HTML kunnen worden opgeslagen.
- Per snippet keuze voor injectie in de `<head>` van de front-end of het WordPress-beheer.
- Snippets kunnen afzonderlijk worden ingeschakeld, uitgeschakeld, bewerkt en verwijderd.
- Codebeheer vereist zowel `manage_options` als `unfiltered_html`.
- Wijzigingen worden in het beveiligingslogboek geregistreerd zonder de code-inhoud zelf op te slaan.
- Beheer-snippets worden bewust niet uitgevoerd op de Extra code-beheerpagina, zodat een foutieve snippet altijd kan worden hersteld.
- Noodstop toegevoegd: `define( 'GS_ICT_DISABLE_EXTRA_CODE', true );` schakelt alle Extra code-output uit.

## 0.6.1
- Algemene WordPress-beheermelding op de maandelijkse onderhoudsdag verwijderd.
- Onderhoudsinformatie blijft alleen zichtbaar binnen de GS ICT-pagina's.
- Werkend getest met WordPress 7.1.4.

## 0.6.0 – 2FA Security Hardening
- Nieuwe password-first loginflow: 2FA verschijnt pas nadat gebruikersnaam en wachtwoord correct zijn geverifieerd.
- Het 2FA-veld is verwijderd van de normale WordPress-inlogpagina.
- 2FA gebruikt nu een kortlevende, eenmalige challenge van 5 minuten met maximaal 5 pogingen.
- Foute wachtwoorden tellen niet langer mee als mislukte 2FA-pogingen en kunnen geen TOTP-code meer als gebruikt markeren.
- Herstelcodes blijven permanent gehasht opgeslagen; de tijdelijke eenmalige weergave wordt nu versleuteld opgeslagen.
- De verplichte 2FA-setup laat alleen nog de specifieke GS ICT setup-actie door.
- QRCode.js wordt lokaal uit de plugin geladen in plaats van vanaf een externe CDN.
- QRCode.js MIT-licentie toegevoegd aan de plugin.
- Niet-interactieve normale wachtwoordauthenticatie voor 2FA-beveiligde administratoraccounts wordt geweigerd; interactieve wp-login.php vereist de tweede factor.

## 0.5.1
- De onderhoudsdatum wordt alleen nog getoond wanneer automatische updates zijn uitgeschakeld.
- Op sites met automatische updates aan verdwijnt de onderhoudskaart op Overzicht volledig.
- Op de Updates-pagina wordt het onderhoudspaneel verborgen wanneer automatische updates aanstaan.

## 0.5.0
- GS ICT-beheer opgesplitst in Overzicht, 2FA, Updates en Beveiligingslogboek.
- Nieuwe consistente admin-opmaak met responsive statuskaarten, panelen en badges.
- Security status toont voortaan automatisch de eerstvolgende vaste onderhoudsdag.
- Handmatig onderhoud staat vast op de eerste maandag van iedere maand.
- De handmatige onderhoudsdatum en datumkiezer zijn verwijderd.
- Updates-pagina bevat alleen het automatische-updatebeleid plus de volgende onderhoudsdag.
- 2FA-beleid, herstelcodes en administratoraccounts zijn samengebracht op de 2FA-pagina.

## 0.4.0
- Security-dashboard toegevoegd met WordPress-, PHP-, update- en 2FA-status.
- Beveiligingslogboek toegevoegd met 90 dagen bewaartermijn voor belangrijke beheer- en beveiligingsgebeurtenissen.
- Globale optie toegevoegd om 2FA voor alle administrators te verplichten, inclusief nieuwe administratoraccounts.
- Nieuwe herstelcodes kunnen door de ingelogde administrator worden gegenereerd na verificatie met de huidige TOTP-code.
- Oude herstelcodes worden bij regeneratie direct ongeldig.
- 2FA-beleid voorkomt dat globale verplichting per account ongemerkt wordt omzeild.

## 0.3.0
- GitHub Releases-updater voor update-meldingen in de normale WordPress pluginlijst.
- Handmatig bijwerken via WordPress zonder telkens een ZIP te uploaden.
- Release-build via GitHub Actions met vaste pluginmap `gs-ict/`.
- Bestaande 2FA- en update-instellingen blijven behouden.

## 0.2.0
- Administrators kunnen 2FA verplichten voor andere administratoraccounts.
- Verplichte gebruikers krijgen na login een eigen 2FA-installatiescherm.
- QR-code plus handmatige TOTP-sleutel tijdens setup.

## 0.1.0
- Eerste versie met TOTP-2FA en beheer van automatische updates.
