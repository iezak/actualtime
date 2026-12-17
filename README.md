# ActualTime

<img src="https://raw.githubusercontent.com/ticgal/actualtime/multimedia/actualtime.png" alt="ActualTime Logo" height="250px" width="250px" class="js-lazy-loaded">

[![License](https://img.shields.io/badge/License-GNU%20AGPLv3-blue.svg?style=flat-square)](https://github.com/ticgal/actualtime/blob/master/LICENSE)
[![Twitter](https://img.shields.io/badge/Twitter-TICGAL-blue.svg?style=flat-square)](https://twitter.com/ticgalcom)
[![Web](https://img.shields.io/badge/Web-TICGAL-blue.svg?style=flat-square)](https://tic.gal/)
[![Web](https://img.shields.io/badge/Web-ActualTime-blue.svg?style=flat-square)](https://tic.gal/glpi/glpi-plugins/actualtime-the-time-tracking-plugin-for-glpi/)
[![Localazy](https://img.shields.io/badge/Translate-Localazy-cyan)](https://localazy.com/p/actualtime#translations)


Adds actual time tracking for GLPI tasks.

## Revisão London para GLPI 12.0.3

Esta revisão reaplica as adaptações London sobre a versão TICGAL 5.0.1. Para os relatórios de tempos por chamado, técnico e solicitante, aplique o [patch do Reports](contrib/reports-1.16.0-glpi12.patch) numa cópia limpa do Reports 1.16.0. [Pacote original](https://github.com/yllen/reports/releases/download/v1.16.0/glpi-reports-1.16.0.tar.gz)

Em uma área de preparação, confira o SHA-256 do tar, extraia-o e aplique o patch antes de instalar o plugin pelo procedimento padrão do GLPI.

```bash
printf '%s\n' '8aa35f448d5628c986a4d661acf1d1e6d797ebdd4c55f1a3b792e1a969467fd5  glpi-reports-1.16.0.tar.gz' | sha256sum --strict -c
tar -xzf glpi-reports-1.16.0.tar.gz --no-same-owner --no-same-permissions
patch --dry-run --batch --forward -d reports -p1 < /caminho/actualtime/contrib/reports-1.16.0-glpi12.patch
patch --batch --forward -d reports -p1 < /caminho/actualtime/contrib/reports-1.16.0-glpi12.patch
```

O acesso é configurado por perfil no Reports. Cada relatório oferece um link permanente para os filtros escolhidos. A validação da integração cobre os relatórios fornecidos pelo ActualTime no GLPI 12.0.3 com PHP 8.3.

### Setup
Install it like any other GLPI plugin from Marketplace, or download and install it in the plugin folder.
### How to use
When a standard user has a **To Do** task in a **ticket, change or project**, (new on ActualTime 3), he/she must click the start button to begin time tracking.
Click on the stop button to end it.
### Additional features
- Running timers
- Planning view 
- New dashboard widgets
- Searchable fields
- Additional ticket stats on the GLPI ticket statistics tab
