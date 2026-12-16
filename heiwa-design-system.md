# Heiwa Parts — Design System

> Single source of truth for the UI. Extracted from the "Heiwa Parts" Claude Design
> canvas. Give this file to Claude Code as the reference for every screen so the whole
> app stays consistent. When a screen is built, it should use these tokens and component
> recipes — never ad-hoc colors, spacing, or font sizes.

---

## 1. Foundations

### 1.1 Color tokens

| Token | Hex | Use |
|---|---|---|
| `brand` | `#2954a6` | Primary buttons, links, active nav, logo tile, focus ring |
| `brand-deep` | `#1f4389` | Link hover, pressed, strong accents (rank S tile) |
| `brand-tint` | `#e9effa` | Soft brand background (chips, selected row, avatar) |
| `ink` | `#111827` | Primary text |
| `ink-muted` | `#4b5563` | Secondary text |
| `ink-faint` | `#6b7280` | Meta text, placeholders |
| `line` | `#e6e8ec` | Borders, dividers (inputs use `#d9dde3`) |
| `line-soft` | `#eef0f3` | Inner row dividers |
| `canvas` | `#f6f7f9` | Page background |
| `surface` | `#ffffff` | Cards, header, inputs |
| `action` | `#ea580c` | "Admin must act" accent (dots, progress) |
| `alert-badge` | `#c2410c` | Notification count badge |
| `success` | `#22a35a` | Done / delivered |
| `danger` | `#dc2626` | Failed / declined |

### 1.2 Tailwind config (drop into `tailwind.config.js`)

```js
theme: {
  extend: {
    colors: {
      brand:      { DEFAULT: '#2954a6', deep: '#1f4389', tint: '#e9effa' },
      ink:        { DEFAULT: '#111827', muted: '#4b5563', faint: '#6b7280' },
      line:       { DEFAULT: '#e6e8ec', soft: '#eef0f3', input: '#d9dde3' },
      canvas:     '#f6f7f9',
      action:     '#ea580c',
      'alert-badge': '#c2410c',
      success:    '#22a35a',
      danger:     '#dc2626',
    },
    fontFamily: {
      sans: ['Inter', 'Noto Sans JP', 'system-ui', 'sans-serif'],
      mono: ['JetBrains Mono', 'monospace'],
    },
    borderRadius: { card: '10px', field: '6px' },
  },
}
```

### 1.3 Typography

- **Inter** — all UI text. Weights used: 400, 500 (550 for buttons), 600, 650 (headings), 700.
- **Noto Sans JP** — Japanese text (vendor portal, bilingual labels). Load alongside Inter; the `sans` stack falls through to it.
- **JetBrains Mono** — request IDs (`HP-24116`), chassis numbers (`NT31-215440`), tracking numbers. Apply `font-mono`.
- `font-variant-numeric: tabular-nums` on any screen with tables of numbers/money.

**Scale (px):** page title 24/650 · section heading 16/650 · body 14/400 · meta 12–13 · hero (auth) 44/700.

### 1.4 Spacing & shape

- Card: `bg-surface border border-line rounded-card p-6` (24px). Section gap 20px.
- Field radius 6px (`rounded-field`); button radius 6px (10px on the big auth buttons).
- Page content max-width ~1360px, centered, padding `28px 24px 48px`.
- Focus ring (inputs): `border-2 border-brand` + `box-shadow: 0 0 0 3px rgba(41,84,166,0.14)`.

---

## 2. Status vocabulary (THE most important table)

One lifecycle, three audiences. The **color meaning is fixed**: warm = admin must act, slate =
waiting on vendor, violet = waiting on buyer, teal = with carrier, green = done, red = failed.
The buyer and vendor NEVER see the admin label — they see their own column. This is the visual
half of the three-party isolation already enforced in the backend.

| Internal status | Admin label | Pill bg / text / dot | Buyer sees | Vendor sees (日本語) |
|---|---|---|---|---|
| new | **New** | `#fff3d6` / `#8a4b00` / `#e08a00` (warm) | Received | — |
| vendor_inquiry | **Vendor inquiry** | `#eef0f3` / `#374151` / `#8b95a3` (slate) | Sourcing | 未回答 |
| quotes_to_review | **Quotes to review** | `#ffe8d9` / `#9a3412` / `#ea580c` (warm) | Sourcing | 回答済み |
| quoted_to_buyer | **Quoted to buyer** | `#efebfc` / `#5332a8` / `#7c5ce0` (violet) | Options ready | 回答済み |
| awaiting_payment | **Awaiting payment** | `#e2d9f7` / `#3f2391` / `#4c2fb0` (violet deep) | Awaiting payment | 回答済み |
| paid | **Paid · confirm order** | `#ffe8d9` / `#9a3412` / `#ea580c` (warm) | Paid | — |
| order_confirmed | **Order confirmed** | `#dfe3e9` / `#1f2937` / `#4b5563` (slate deep) | Preparing | 注文確定 |
| shipped | **Shipped** | `#e2f2f5` / `#0e5566` / `#1b8aa3` (teal) | Shipped | 発送済み |
| received | **Received** | `#e2f4e8` / `#17603a` / `#22a35a` (green) | Delivered | 完了 |
| procurement_failed | **Procurement failed** | `#fdeceb` / `#9b1c1c` / `#dc2626` (red) | Unavailable | — |

> URL-sourced requests reuse `order_confirmed` but the admin label reads **"Purchased from URL"**
> (you already have `adminStatusLabel()` for this). Keep that override.

**Pill markup recipe:**
```html
<span class="inline-flex items-center gap-1.5 rounded-full pl-2 pr-2.5 py-[3px] text-xs font-semibold"
      style="background:{bg};color:{fg}">
  <span class="w-1.5 h-1.5 rounded-full" style="background:{dot}"></span>{label}
</span>
```

### 2.1 Per-quote badges (admin only, inside a request)
Free `#f1f3f6/#4b5563` · Presented `#efebfc/#5332a8` · Buyer-selected `#e9effa/#1f4389` · Paid `#e2f4e8/#17603a` · Order confirmed `#2954a6/#ffffff`.

### 2.2 Quality rank chips
S "Like new / 新品同様" `#1f4389/#fff` · A "Good used / 良品" `#e9effa/#1f4389` · B "Fair / 並品" `#fff3d6/#8a4b00` · C "As-is / 難あり" `#f1f3f6/#4b5563`. Chip = 30px square, rounded 6px, weight 700.

---

## 3. Core components

### 3.1 App shell / top bar
White bar, 60px min height, bottom border `#e6e8ec`. Left: logo tile (28px, brand bg, white "H", 700) + "Heiwa Parts" (16/650) + **role chip** (`Admin` brand-tint, `Buyer`, `Vendor`). Center: nav links (active = `bg-#f1f4f9` ink 600; inactive = ink-muted). Right: notification bell + avatar (32px circle, brand-tint bg, initials `#1f4389`) with name + role beneath.

Three portal variants, same shell:
- **Admin** nav: Dashboard · Requests · Orders · Buyers · Vendors · Invoices · Settings
- **Buyer** nav: My requests · New request · (account)
- **Vendor** nav: 受信箱 / Inbox · (account) — language-aware labels

### 3.2 Page header
`h1` 24/650 (-0.02em tracking) + muted subline (e.g. "Monday, 9 Nov 2026 · 7 requests need your attention"). Right-aligned actions: secondary button (white, `border-#d9dde3`) + primary (brand, with leading icon).

### 3.3 Buttons
- **Primary:** `h-10 px-4 rounded-field bg-brand text-white font-semibold`. Icon 16px leading.
- **Secondary:** same size, `bg-white border border-line-input text-ink font-[550]`.
- **Money button (pay/confirm):** `h-12 rounded-field bg-brand text-white font-semibold`; on submit it **locks, shows a spinner + "Processing payment…", never double-submits** (this is a rule, not decoration — matches your row-lock/no-double-charge backend).

### 3.4 Form field
```html
<label class="flex flex-col gap-1.5 text-[13px] font-semibold">Email
  <input type="email" class="h-[46px] px-3.5 rounded-field border border-line-input
         text-base font-normal focus:border-2 focus:border-brand
         focus:shadow-[0_0_0_3px_rgba(41,84,166,0.14)] outline-none">
</label>
```
Password field: wrap input + a **Show/Hide** text toggle button inside the bordered box.

### 3.5 Table / list rows
Grid columns, header row `bg-#fafbfc` 12/600 muted. Rows are links, `border-b border-line-soft`. **Group into "Needs your action" (warm header strip `#fff4ea`) and "Waiting on others" (`#fafbfc` header).** Each row: mono ID + received time · buyer + country · vehicle + mono chassis · part · vendor-quote progress bar · status pill · updated · chevron. Warm (action) rows use bolder ID weight.

### 3.6 Tabs, search, filters
Tab bar: 46px, active tab = ink 600 + `inset 0 -2px 0 #2954a6` underline + count chip. "Needs action" count chip is warm. Search: 38px pill input with magnifier icon + `/` kbd hint. Filter buttons: white, `border-#d9dde3`, "Label: value ▾".

### 3.7 Notifications
Bell button 40px with `#c2410c` count badge (2px white ring). Panel: 392px card, shadow, header "Notifications" + "Mark all as read", filter chips (All / Unread / Payments), rows with a colored icon tile (icon + color keyed to event type: pay=green, quote=orange, new=amber, ship=teal, user, fail=red, clock=slate), unread = blue dot + tinted bg.

### 3.8 Toasts
White card, shadow `0 8px 20px rgba(17,24,39,0.08)`, round icon dot (color by type), title 13/600 + body 13 muted, optional text action (brand). Success/alert/info variants.

### 3.9 Empty state
Dashed border card, centered: rounded icon tile (brand-tint), bold line, muted explainer, optional outline button. Bilingual where vendor-facing (e.g. "未回答の打診はありません / 新しい打診が届くとメールでお知らせします。").

### 3.10 Loading skeleton
Pill-shaped grey bars (`#eceff3` / `#f2f4f7`) in the row shape, `aria-busy`. Money buttons show spinner + disabled.

---

## 4. Auth — split screen

Two columns, collapses to single column under 860px.

**Left (brand panel):** `bg-#2954a6` with a 40px grid overlay
(`linear-gradient(rgba(255,255,255,.06) 1px, transparent 1px)` × 2, `background-size:40px 40px`).
Contents top-to-bottom: logo (40px white tile + wordmark) · pill "Japanese auto parts · sourced
for the world" · **H1 44/700 "The right part from Japan. Verified before it ships."** · paragraph ·
3 feature rows (shield "Vetted Japanese suppliers", image "Graded S·A·B·C, with photos", lock
"Secure payment, tracked delivery") · a floating sample quote card · footer (© 2026 Heiwa Auto ·
Yokohama · Privacy · Terms). Feature list + floating card hide on mobile.

**Right (form panel):** white, vertically centered, form `max-w-[400px]`. Top-right **EN / 日本語**
language toggle (segmented, selected = white chip + shadow).
- **Sign in:** "Welcome back" 24/700 + subtitle · Email · Password (with Forgot link + Show/Hide) ·
  "Keep me signed in" checkbox (accent brand) · primary **Sign in** (h-48, radius 10) · divider
  "New to Heiwa Parts?" · outline **Create a buyer account** · note that Japanese suppliers sign in
  on the same screen (bilingual) · footer lock line "Encrypted connection · we'll never ask for
  your password by email".
- **Sign up (buyer):** same frame, fields per `AuthSignup.dc.html` (name, company, country +
  dialing code, phone, email, password with strength rules). Buyers self-register; vendors are
  created by admin.

Password rules to enforce (registration, change, reset): min length, **≥1 uppercase, ≥1 special
character** (you decided on this); show inline helper text.

---

## 5. Screen inventory → Laravel view map

Map each canvas board to its Blade/Livewire view. Fill the right column against your repo.

| # | Canvas board | What it is | Your view (Livewire/Blade) |
|---|---|---|---|
| A1 | AuthLogin | Sign in (split screen) | `auth/login` |
| A2 | AuthSignup | Buyer register | `auth/register` |
| A3 | AuthMobile | Auth at phone width | (responsive of above) |
| 0 | AdminDashboard | KPI dashboard | admin dashboard |
| 1 | Main | Admin request board | admin requests index |
| 2a | AdminDetail | Request detail (review & present) | admin request detail |
| 2b | AdminOrder | Confirm order to vendor | admin order confirm |
| 8 | AdminSettings | Settings | admin settings |
| 3 | BuyerRequest | Buyer new request | buyer request create |
| 4 | BuyerQuotes | Buyer quote options | buyer quotes |
| 5 | BuyerCheckout | Buyer checkout & payment | buyer checkout |
| 6 | VendorInbox / EN | Vendor inbox 受信箱 | vendor inbox |
| 7 | VendorQuote / EN | Vendor quote form 見積作成 | vendor quote form |
| 10a | VendorShipOrder / EN | Confirmed, awaiting shipment | vendor order |
| 10b | VendorShipForm / EN | Mark as shipped 発送登録 | vendor ship form |
| 10c | VendorShipped / EN | After shipped | vendor shipped |
| 9 | System | Status/notifications style guide | (reference only) |

---

## 6. Recommended build order

1. **Foundation** — Tailwind tokens (§1.2), fonts, a `x-app-layout` shell (§3.1) + reusable Blade
   components: `<x-status-pill>`, `<x-btn>`, `<x-field>`, `<x-card>`, `<x-rank-chip>`. Everything
   else reuses these, so do this first.
2. **Auth** (A1/A2) — already in progress; finish against §4.
3. **Admin request board** (Main) + **request detail** (AdminDetail) — the broker's daily screen.
4. **Buyer** flow — request → quotes → checkout.
5. **Vendor** flow — inbox → quote → ship, with EN/JA.
6. **Dashboard** + **Settings** polish.

Build each screen with the shell + shared components; verify in the browser against the matching
canvas board before moving on.
