# Admin UI — "Campfire & Coffee"

How the Filament admin (`/admin`) looks, why, and what is still open.
The public site and the staff portal (`/staff`) already share the brand
tokens in `resources/css/app.css`; this brings the admin onto the same
language.

## Direction

| Idea | Where it shows |
| --- | --- |
| **Forest at night**: deep pine green carries the brand | Primary palette (buttons, links, active states), login background, dashboard hero, sidebar card |
| **Ivory paper / espresso**: warm neutrals instead of cool grays | `gray` palette = `CampePalette::ROAST`; light mode reads like paper, dark mode like coffee |
| **One ember accent**: the campfire | Active sidebar notch and icon, section icons, the horizon line under the topbar, "Đặt chỗ" bars on the dashboard chart |
| **Same type as the site** | Be Vietnam Pro (self-hosted via fontsource, no third-party font request) |
| **Calm surfaces** | 14px radius, soft warm shadows, tinted table headers, gentle row hover |

## Files

- `resources/css/filament/admin/theme.css`: Filament Vite theme entry (imports Filament, fonts, the two files below).
- `resources/css/filament/admin/brand.css`: the look (canvas, topbar, sidebar, surfaces, login, dashboard hero and KPI cards).
- `resources/css/filament/admin/views.css`: layout classes for Campe's custom admin views (`.campe-*`), formerly inline in `admin-styles.blade.php`.
- `app/Filament/Support/CampePalette.php`: forest and roast palettes, kept equal to the site tokens.
- `resources/views/filament/brand-logo.blade.php`: tent-and-ember wordmark.
- `resources/views/filament/sidebar-footer.blade.php`: role + branch scope card with shortcuts to the website and the staff portal.

After changing CSS run `npm run build` (or keep `npm run dev` running).

## UX changes in the panel

- **Dashboard opens with a greeting hero**: date, scope (whole system or the admin's branch), today's arrivals/departures/open orders, and shortcuts (Đặt chỗ, Đơn hàng, Cổng nhân viên, Báo cáo when allowed).
- **KPI cards** have icons and tones (alert when there are open issues, ember for money and orders) and lift on hover; reduced-motion users get no movement.
- **Sidebar**: accordion groups (unchanged behaviour), clearer active item (white pill + ember notch), footer card showing who you are and where you work, so a Branch Admin always sees which branch they are scoped to.
- **Ctrl/⌘ + K** focuses global search.
- **Unsaved-changes alert** when leaving a form with edits.
- **Login** sits on a night-forest scene with an ember glow; the card carries the logo.

## Ideas not done yet (proposals)

Admin panel
1. Per-resource list presets: default the reservations list to "Chờ nhận phòng" for branch roles and "Tất cả" for Super Admin.
2. Stat widgets on resource list headers (orders today, pending transfers) using the existing reporting services — data only from the database, per rule 9.
3. Empty-state illustrations (tent, cup) for empty tables instead of the generic icon.
4. A compact "front desk" density toggle for tables used at the counter.
5. Dark mode check pass on the custom views (workforce calendar, food inventory) — they inherit the espresso palette but were designed in light mode.

Public site
1. Hero photography with a warm grade and the same ember horizon line as the admin topbar, so emails/admin/site feel like one product.
2. Menu page as a "chalkboard" card grid (drink photo, roast notes, price) with sticky category chips on mobile.
3. Booking flow: show the stay as a ticket (dates, tent, guests, total) that stays pinned on mobile while the guest fills in details.

Staff portal (`/staff`)
1. Large-touch "today" board: arrivals, departures, open orders as three columns with one-tap actions.
2. Ember badge for anything waiting on staff (handover, transfer confirmation) in the bottom navigation.
