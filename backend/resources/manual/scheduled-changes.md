---
title: Scheduled changes
summary: See the setting changes waiting for their time, apply one early, or cancel it.
part: Set up the system
order: 240
icon: heroicon-o-clock
roles: [admin]
feature: F0
screen: App\Core\Filament\Resources\ScheduledChanges\ScheduledChangeResource
---

When you save a change in [POS settings](pos-settings.md) with an **Apply from** date and time, it waits here until then. The system applies it on time by itself, and the terminals reload.

Open it from the menu: **Settings → Scheduled Changes**.

![Scheduled changes, with the filters open](screens/scheduled-changes-list.png)

- [[1]] **Filters**: the list opens showing **Pending** changes only. Change **Status** to see applied, cancelled or failed ones too.
- [[2]] **What** changes, and **where** under it (the whole installation, an outlet or a terminal).
- [[3]] The **new value**, **when** it applies, and **who** scheduled it.
- [[4]] **Status**: *Pending* (waiting), *Applied*, *Cancelled* or *Failed*. Point at *Failed* to see why.

## Apply a change now

1. Click **Apply now** in its row.
2. Click **Confirm**.

The message **Change applied.** confirms it, and the terminals reload.

## Cancel a change

1. Click **Cancel** in its row.
2. Click **Cancel the change** (or **Keep it** to leave it).

The change will not be applied, and the current value stays. Only a *Pending* change can be cancelled.

> [!WARNING]
> If a change shows **Failed**, it was **not** applied. Point at the badge to read why, then make the change again in POS settings. The dashboard's **Scheduled changes** card turns red while there is a failed change.
