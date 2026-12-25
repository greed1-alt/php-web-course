# Диаграммы курсовой работы

Каждая диаграмма хранится в редактируемом исходнике и в экспорте (SVG – вектор, PNG – для записки).

| Рисунок в записке | Исходник | Экспорт | Что показывает |
|---|---|---|---|
| 1.1 | `02-as-is.drawio` | `02-as-is.svg`, `.png` | процесс AS-IS (UML activity с дорожками) |
| 1.2 | `01-context.mmd` | `01-context.svg`, `.png` | контекст подсистемы в КИС Parsimony |
| 2.1 | `03-to-be.drawio` | `03-to-be.svg`, `.png` | процесс TO-BE |
| 2.2 | `04-states.drawio` | `04-states.svg`, `.png` | жизненный цикл заказа |
| 2.3 | `05-erd.drawio` | `05-erd.svg`, `.png` | ER-диаграмма по сущностям `bizflow/src/Entity` |
| 2.4 | `06-containers.drawio` | `06-containers.svg`, `.png` | контейнеры и компоненты (C4) |
| 2.5 | `07-seq-status.mmd` | `07-seq-status.svg`, `.png` | смена статуса через REST API |
| 3.1 | `08-seq-create.mmd` | `08-seq-create.svg`, `.png` | оформление заказа, транзакция |

- `.drawio` открывается в draw.io / diagrams.net (desktop или app.diagrams.net → File → Open).
- `.mmd` собирается Mermaid CLI: `npx -p @mermaid-js/mermaid-cli mmdc -i 01-context.mmd -o 01-context.svg -c mermaid-config.json -b white`
  или открывается в https://mermaid.live.

При изменении сущностей сначала обновите ERD и словарь данных (записка, раздел 2.2), затем требования и трассируемость.
