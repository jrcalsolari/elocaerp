# Field mobile — benchmark UX (Dayflow premium)

Referência para os apps `field-technician` e `field-manager`. Identidade **Dayflow**: tipografia forte, strip de dias, hero operacional, timeline de visitas, tab bar flutuante. Paridade semântica com o ERP web Field.

## Princípios Dayflow

| Princípio | Regra Gestão Hub |
|-----------|----------------|
| Hierarquia tipográfica | Cliente e hora dominantes; O.S. e endereço secundários |
| Strip + Hero + Timeline | Dias horizontais → próxima visita + progresso → lista com espinha |
| Status glanceable | Pastéis em chip/faixa; não saturar a tela |
| Uma CTA primária | Rodapé ink (`PrimaryFooterCTA`) na execução |
| Offline visível | `OfflineBanner` + `SyncStatusBanner` |
| Toque em campo | Alvos ≥ 48dp; `PressableScale` |
| Feedback | Toast; skeleton; haptics em transições críticas |

## Síntese de referências (padrões, não cópia)

| Inspiração | Adotado | Evitado |
|------------|---------|---------|
| Agenda premium | Strip de dias, hora grande, pastéis por tipo | Stagger caótico, FAB sem função |
| Home produtividade | Saudação, hero da missão, tab flutuante | Grid genérico, glow |
| Field service | Mapa + sheet, CTAs legíveis | Marketing stock |
| Logística | Timeline, evidências POD | Roxo marca, ID como título |

## Paridade ERP web

| Web | Mobile |
|-----|--------|
| `StatusBadge` | `StatusChip` + `statusColors` |
| `ShowSection` | Agrupamento tipográfico + `Card` quando elevação ajuda |
| Cockpit gestor | Resumo com KPI hero + secundários |

Código âncora web: `resources/js/Pages/Field/Visits/Partials/VisitShowPanel.jsx`.

## Checklist gate PR

- [ ] Contraste WCAA AA (ink, surface, chips)
- [ ] Alvos ≥ 48dp
- [ ] Empty + skeleton
- [ ] Offline banner testado
- [ ] Font scale do SO não quebra layout
- [ ] Screenshots login, home, visita, resumo gestor
- [ ] `FieldMobileApiTest` verde
- [ ] `npm run web:export:demo` nos dois apps

Ver [`apps/field-shared/DESIGN.md`](../../../apps/field-shared/DESIGN.md).
