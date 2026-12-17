# Heiwa Parts — Phase 5: Fulfilment & Shipment Spec

> Source of truth for the shipment flow after an order is confirmed to a vendor.
> Decisions confirmed with the client/owner. Build to this; don't re-derive from memory.
> Keep three-party isolation throughout (buyer never sees vendor/cost; vendor never sees buyer).

## 1. Overview — two legs, one order

```
ordered_to_vendor
   │  (Leg 1) vendor ships or hands the part to Heiwa
   ▼
in_transit_to_us        ← NEW status
   │  admin receives + inspects the part at the warehouse
   ▼
at_warehouse            ← NEW status
   │  (Leg 2) admin ships the part to the buyer
   ▼
shipped
   │  buyer confirms receipt (admin can override)
   ▼
received
```

**URL-sourced orders** skip Leg 1 entirely: `ordered_to_vendor` → admin marks received → `at_warehouse` → `shipped` → `received`. (There is no vendor to ship, as already handled by `MarkPurchasedFromUrlAction`.)

## 2. Status machine

Add two cases to `RequestStatus`: `in_transit_to_us` and `at_warehouse`. Full enum becomes:
`new, vendor_inquiry, quoted, awaiting_payment, paid, ordered_to_vendor, in_transit_to_us, at_warehouse, shipped, received, procurement_failed`.

Per-audience labels & colours in `config/statuses.php` (resolves the current single-`shipped` conflict — each audience only sees its own leg):

| Status | Admin label (colour) | Buyer label | Vendor label (JA) |
|---|---|---|---|
| ordered_to_vendor | Order confirmed (slate) | Preparing | 注文確定 |
| **in_transit_to_us** | In transit to us (slate — waiting on carrier) | Preparing | 発送済み (their leg done) |
| **at_warehouse** | At warehouse · ready to ship (**warm — admin must act**) | Preparing | 入荷済み (received by Heiwa; vendor job complete) |
| shipped | Shipped to buyer (teal) | Shipped | — (vendor not involved in Leg 2) |
| received | Delivered (green) | Delivered | — |

The **buyer** only ever sees Preparing → Shipped → Delivered. The **vendor** sees 注文確定 → 発送済み → 入荷済み, then nothing further. Keep the derived `quotes_to_review` and the URL "Purchased from URL" override as they are.

## 3. New `part_requests` columns (one migration)

**Leg 1 — vendor → Heiwa:**
- `vendor_shipped_at` (timestamp, nullable)
- `vendor_carrier` (string, nullable) — from the JP carrier list or free text
- `vendor_tracking` (string, nullable) — null when the vendor hand-delivers (carry)
- `vendor_invoice_path` (string, nullable) — uploaded invoice, private disk
- `received_at_warehouse_at` (timestamp, nullable)

**Leg 2 — Heiwa → buyer:**
- `shipped_to_buyer_at` (timestamp, nullable)
- `buyer_carrier` (string, nullable)
- `buyer_tracking` (string, nullable)
- `delivered_at` (timestamp, nullable)

(Timestamps double as the audit record for each transition, alongside the activity log.)

## 4. Carriers — `config/carriers.php`

Two fixed lists, each with an "Other" free-text fallback:
- **Domestic (Leg 1):** Yamato (ヤマト運輸), Sagawa (佐川急便), Japan Post (日本郵便), Seino (西濃運輸), + Other.
- **International (Leg 2):** EMS (Japan Post), DHL Express, FedEx, Sea freight (consolidated), + Other.

When "Other" is chosen, the carrier is entered as free text into the same `*_carrier` column. (A config array now; can become an admin-managed setting later.)

## 5. Actions

| Action | Who | Guard | Effect |
|---|---|---|---|
| `MarkVendorShippedAction` | confirmed vendor | status `ordered_to_vendor`, request not URL-sourced | sets `vendor_shipped_at` + carrier/tracking (+ invoice if uploaded); status → `in_transit_to_us`; notify admin |
| `MarkReceivedAtWarehouseAction` | admin | status `in_transit_to_us` **or** (`ordered_to_vendor` for URL-sourced) | sets `received_at_warehouse_at`; status → `at_warehouse` |
| `ShipToBuyerAction` | admin | status `at_warehouse` | sets `shipped_to_buyer_at` + buyer carrier/tracking; status → `shipped`; notify buyer with tracking |
| `ConfirmDeliveryAction` | buyer (own request) **or** admin override | status `shipped` | sets `delivered_at`; status → `received`; notify admin |

Each action is idempotent/guarded (re-submitting a completed transition is refused), mirrors the existing action patterns, and logs to the activity log.

## 6. Invoice upload (vendor)

- Field `vendor_invoice` — single file, **optional** (the vendor may invoice offline), rules: `mimes:pdf,jpg,jpeg,png`, `max:10240` (10 MB).
- Stored on the **default (private, S3-in-prod) disk** under `vendor-invoices/`, path saved to `vendor_invoice_path`. Never public.
- Only the confirmed vendor and admin can see/download it; never the buyer.

## 7. Screens

**Vendor** (on the confirmed-order panel of the request page — design 10a/10b/10c):
- When `ordered_to_vendor`: a "Mark as shipped / handed over" form — delivery reflects their `delivery_method` (carry = no carrier/tracking needed; deliver/ship = carrier + tracking), optional invoice upload. (Design 10b 発送登録.)
- After: an "after shipped / received by Heiwa" read-only summary. (Design 10c.)

**Admin** (on the request detail page):
- When `in_transit_to_us` (or `ordered_to_vendor` + URL-sourced): a **"Mark received at warehouse"** action (shows the vendor's carrier/tracking + invoice link for reference).
- When `at_warehouse`: a **"Ship to buyer"** form (international carrier + tracking; the buyer already paid the shipping method at checkout).
- Stepper + board extend to the new statuses (`at_warehouse` is a warm "needs action" state).

**Buyer** (on the request page):
- Once `shipped`: show the carrier + **tracking** (mono) and a **"Confirm receipt"** button. Once `received`: delivered state. Never shows vendor leg details.

## 8. Notifications (reuse the branded template)

- Vendor marked shipped → **admin**: "Part shipped to you — REQ-… (carrier/tracking)".
- Admin shipped to buyer → **buyer**: rich email with a status box + tracking (carrier + tracking number); buyer-safe only.
- Buyer confirmed delivery → **admin**: "Delivered — REQ-… closed".
- (Admin "received at warehouse" needs no buyer/vendor email; the vendor already sees 入荷済み.)

## 9. Out of scope for this phase (deferred)

- **`procurement_failed` + refund flow** — waits on the client's refund-policy decision (on the client-confirm list).
- Real DHL/international rate calculation (`DhlRateCalculator` stays the ¥15,000 placeholder).
- Admin-managed carrier lists (config array is enough for now).
- Real-time (Reverb/Horizon) and full JA activation.

## 10. Build order (each stage tested + committed)

1. **Foundation** — this spec committed; 2 new enum cases; migration for the new columns; `config/carriers.php`; `config/statuses.php` labels/colours for the new statuses + corrected per-audience `shipped`/`received`. No UI/actions yet.
2. **Leg 1** — `MarkVendorShippedAction` + vendor "mark shipped/handed over" screen + invoice upload + admin notification.
3. **Admin receive** — `MarkReceivedAtWarehouseAction` + admin UI (incl. URL-sourced path).
4. **Leg 2** — `ShipToBuyerAction` + admin "ship to buyer" + rich buyer tracking email.
5. **Buyer** — tracking display + `ConfirmDeliveryAction` (buyer + admin override) + stepper/board updates.
6. Full-flow test: paid → vendor ship → received → ship to buyer → delivered, with isolation holding at every step.
