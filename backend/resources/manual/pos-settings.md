---
title: POS settings
summary: Set the business details, tax, money, orders, receipts and more, for the whole hotel, one outlet or one terminal.
part: Set up the system
order: 200
icon: heroicon-o-cog-6-tooth
roles: [admin, manager]
feature: F0
screen: App\Core\Filament\Pages\PosSettings
---

**POS settings** holds every setting the POS uses: the business name and logos, language and currency, rounding, tax, discounts, orders, receipts, cash-up, security, guest privacy and terminal behaviour.

Open it from the menu: **Settings → POS settings**.

## The three levels

A setting can be set at up to three levels. The closest one wins:

| Level | Applies to | Example |
|---|---|---|
| The whole installation | Every outlet and terminal | The business name, the tax rates |
| One outlet | Every terminal in that outlet | The pool bar's receipt footer |
| One terminal | That terminal only | A bigger receipt font at the front desk |

So a terminal uses its own value if it has one, otherwise its outlet's, otherwise the installation's, otherwise the built-in default.

> [!NOTE]
> Some settings only make sense at one level. A field you can't set at the level you picked is simply not shown. For example, **Receipts** shows only for an outlet or a terminal.

## The screen

![POS settings for the whole installation](screens/pos-settings-installation.png)

- [[1]] **Change the settings of**: pick the level: the whole installation, one outlet or one terminal. A second box then asks which outlet or terminal.
- [[2]] **Apply from**: leave it empty to save now, or pick a date and time to schedule the change.
- [[3]] **Groups**: click a group to see its settings.
- [[4]] **Where the value comes from**, above each field (see below).
- [[5]] **Undo changes** and **Save**, always in the header bar.

Above each field, small text says where its value comes from:

- **Set here** (copper): the value is set at this level. The **↶** button next to it resets it.
- **Inherited from Installation** or **Inherited from Outlet**: the value comes from the level above.
- **Default**: nobody has set it; the built-in value applies.

## Change a setting

1. Under **Change the settings of**, pick the level.
2. If you picked an outlet or a terminal, choose which one.
3. Click the group on the left, for example **Receipts**.
4. Change the fields you need. Point at **ⓘ** for help on a field.
5. Click **Save** (or press [[kbd:Ctrl+S]]).

The message **Saved 2 changes. The terminals reload them now.** confirms it. The terminals pick up the new values within seconds; nobody needs to restart.

![The Receipts settings of one outlet. Each field says where its value comes from: here, the default](screens/pos-settings-outlet.png)

> [!TIP]
> Only fields you actually changed are saved. A value you leave alone keeps following the level above, so a later change at that level still reaches it.

If a value is wrong, the field turns red and **nothing** is saved until you fix it. **Undo changes** puts back the saved values.

## Go back to the inherited value

1. Pick the level where the value is **Set here**.
2. Click **↶** next to the field.
3. Click **Confirm** in the pop-up.

The field now shows **Inherited from …** again, and uses the value from the level above.

## Schedule a change for later

Use this for a change that must start at a set time, such as a new tax rate from the 1st of the month.

1. Pick the level and change the fields, as above.
2. In **Apply from**, pick the date and time.
3. The **Save** button now says **Schedule changes**. Click it.

The message says when the change will apply, for example **Scheduled 1 change for Tue 1 Dec, 00:00.** Until then the change waits in [Scheduled changes](scheduled-changes.md), where you can apply it early or cancel it.

## What a manager can change

Admins can change everything. **Managers** can change only the **Orders**, **Receipts** and **Terminals** groups, for one outlet or one terminal. They start at their outlet, and other fields show greyed out.

> [!IMPORTANT]
> The business name, tax and money settings affect every bill. Change them only when the hotel's accounts team has agreed, and preferably with **Apply from** set to the start of a business day.
