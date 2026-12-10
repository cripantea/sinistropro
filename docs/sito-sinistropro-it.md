# Sito sinistropro.it

Il sito pubblico (HTML statico) sta in `site/`. Ogni push su `main` che cambia `site/**` lancia `.github/workflows/sito.yml`: controlli (file indispensabili, niente segnaposto, JSON-LD, sitemap, JS), poi rsync su `cristi@srv961648.hstgr.cloud:/var/www/html/sinistropro-site/` con la chiave `SSH_PRIVATE_KEY` già presente, poi verifica in produzione. Il deploy dell'app (`deploy.yml`) ignora `site/**`.

Brand: `_brand/v2` (variante Luce, blu e giallo SinistroPro). Regola: mai testi contro il prodotto.
La vecchia cartella locale `~/hacker/sinistropro-website` con `deploy.sh` non va più usata per pubblicare.
