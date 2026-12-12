# Field mobile — design system Dayflow (`field-shared`)

Benchmark e critérios de gate: [`docs/design/field-mobile/UX-BENCHMARK.md`](../../docs/design/field-mobile/UX-BENCHMARK.md).

## Tokens v3 — Dayflow

- `theme/tokens.ts` — canvas, ink (CTA), primary, tipografia (`displayHero`, `timeHero`, …), radius 16–24, sombras soft-UI.
- Fonte: **Inter** (`useFieldFonts` nos `AppShell`).
- `touchMinHeight` 48.

## Composição de telas

- **GreetingHeader** — saudação contextual + avatar/iniciais.
- **WeekStrip** — faixa horizontal de dias; dia ativo em círculo **ink** (anel tenant no “hoje”).
- **FieldBootstrapScreen** — splash de bootstrap/fontes/lazy routes (logo + mensagem); variante `error` com retry offline.
- **FieldSessionBootGate** — overlay enquanto `hydrateSession` roda ou falha sem bootstrap (envolve `MainTabs`).
- **SuccessMomentOverlay** + `useSuccessMoment` — feedback full-screen ao concluir visita (técnico).
- **DayHero** — próxima visita + progresso do dia (substitui chips iguais).
- **VisitBookingRow** — timeline: hora dominante, cliente, accent pastel do tipo.
- **FloatingTabBar** — tab bar em pílula elevada; haptic leve ao trocar aba (device).
- **WeekStrip** — spring no dia selecionado + haptic de seleção ao mudar data.
- **`useFieldHaptics`** — selection / light impact / success (no-op na web).
- **`VisitDetailChrome`** — detalhe da visita: header expande/colapsa ao rolar + barra compacta **glass** sticky.
- **`GlassSurface` / `GlassChrome`** — blur nativo (fallback translúcido na web); tab bar flutuante usa `GlassChrome`.
- **`DayHero`** — orb ambient + parallax ao scroll da lista (`scrollY`).
- **Mapa** — `MapScreenChrome` e `MapVisitBottomSheet` em `GlassChrome`; sheet **arrastável** (snap) com preview de visitas.
- **Resumo gestor** — `CockpitHeroPanel` (glass + KPI animado via `AnimatedNumber`).
- **Notificações** — `NotificationsInboxHero` (glass, contador animado, marcar lidas).
- **Nova visita (gestor)** — `FieldStackScaffold` + strip de progresso + wizard (`WizardStepPills` com trilha animada e accent do tenant) + `MenuGlassSection`.
- **Login** — `WizardStepPills` + logo em `GlassChrome`; haptics em continuar/entrar.
- **Menu** — `MenuCockpitPanel` (KPIs animados) + `MenuGlassSection` (grupos de links).
- **Telas empilhadas (menu)** — `FieldStackScaffold` + `StackStatsStrip` + `GlassListCard` + `FadeInUp` nas listas.
- **Busca** — `SearchField` em glass; **timeline** — haptic ao abrir visita; **menu links** — haptic leve.
- **Assinatura** — modal em `GlassChrome` + botões com scale.
- **Detalhe da visita** — `DetailSection` / `MenuGlassSection` (glass); transição com faixa accent, checklist animada e haptics.
- **Cockpit gestor** — hero KPI com parallax no scroll; `MetricCard` em glass.
- **Notificações** — `FieldNotificationsList` (hero parallax, agrupamento Hoje/Ontem, rows glass).
- **Formulários de visita** — `FieldFormRenderer` com toggles/media em glass + accent do tenant.
- **Login** — painel de credenciais em `GlassChrome` (sem `Card`).
- **Timeline** — `VisitBookingRow` + `DayHero` em glass; toast glass + haptic por tipo.
- **Feedback** — `SuccessMomentOverlay` glass + haptic; boot (`FieldBootstrapScreen`) e vazios em glass.
- **`useHeroRefreshPulse`** — re-anima `DayHero` após pull-to-refresh.

## Layout

- **`ScreenScaffold`** — fundo canvas; header leve ou manager elevado (ink, não barra flat genérica).
- **`Card`** — sombra suave, sem borda dura quando possível.
- **`PrimaryFooterCTA`** — botão ink full-width.

## Do / don't

- **Do:** uma CTA primária por tela; corpo ≥ 16sp; skeleton em listas; white-label via bootstrap (primary como accent).
- **Do:** CTAs principais em `colors.ink`; primary tenant só em ativo, progresso, dia selecionado.
- **Don't:** grids de cards idênticos para KPIs; headers navy que ocupam metade da tela; bordas laranja/azul em todo item.
- **Don't:** estilos one-off fora de tokens.

## Bootstrap

`GET /field/mobile/bootstrap` → cache (`bootstrap.ts`).

## Web (RF-APC-42)

`npm run web:demo` / `web:export:demo`; paridade visual com native.
