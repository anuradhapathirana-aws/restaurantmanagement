---
title: Outlets and order types
summary: Add a selling point, and choose which order types its POS shows and their service charge.
part: Set up the system
order: 210
icon: heroicon-o-building-storefront
roles: [admin]
feature: F0
screen: App\Core\Filament\Resources\Outlets\OutletResource
---

An **outlet** is a selling point in the hotel: the main restaurant, the pool bar, room service. Each terminal belongs to one outlet, and each outlet chooses the **order types** its POS shows (Dine-in, Takeaway, Room service and so on).

Open it from the menu: **Settings → Outlets**.

![The list of outlets](screens/outlets-list.png)

- [[1]] The outlet's name, with its short **code** under it.
- [[2]] How many order types its POS shows, and how many terminals it has.
- [[3]] **Edit** opens the outlet.

## Add an outlet

1. Click **New outlet** in the header bar.
2. Fill in the fields:

| Field | What to enter |
|---|---|
| Name | The name staff know it by, e.g. *Pool bar* |
| Code | Short and unique, e.g. **POOL**. Letters, digits, - or _ only; it is saved in capitals. |
| Kind | Restaurant, Bar, Room service or Other |
| Order in lists | Lower numbers come first in lists |
| Active | Off = the outlet is not used |

3. Click **Create**.

The outlet opens for editing, with its **Order types** section now showing.

## Choose the order types and service charge

![An outlet's order types, saved with the outlet](screens/outlets-edit.png)

1. Open the outlet with **Edit**.
2. In **Order types** [[1]], for each order type:
   - **Shown on the POS**: on = a tab for it on this outlet's POS;
   - **Service charge %**: added to bills of that type, e.g. **10** for dine-in. Up to 2 decimals;
   - **Tab order**: the place of the tab on the POS, lowest first.
3. Click **Save changes** [[2]].

The outlet's terminals reload the order types straight away.

> [!NOTE]
> **Room service** only shows when the hotel has the Rooms module. The outlet's **address, phone and receipt footer** are not here: set them in [POS settings](pos-settings.md) at the **One outlet** level.

## Stop using an outlet

Open it, switch **Active** off and click **Save changes**. Its history stays, and you can switch it back on at any time. Move its terminals to another outlet first ([Terminals](terminals.md)).
