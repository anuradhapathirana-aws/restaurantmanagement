---
title: Terminals and pairing a device
summary: Add each till, front desk, waiter tablet and kitchen screen, connect its device with a pairing code, and cut off a lost one.
part: Set up the system
order: 230
icon: heroicon-o-computer-desktop
roles: [admin, manager]
feature: F0
screen: App\Core\Filament\Resources\Terminals\TerminalResource
---

A **terminal** is one place where the POS runs: a till at the counter, the front desk, a waiter's tablet, or a kitchen or bar screen. You add the terminal here first, then **pair** the actual device (the computer or tablet) to it with a one-time code.

Open it from the menu: **Settings → Terminals**.

![The list of terminals](screens/terminals-list.png)

- [[1]] The terminal's **code**, with where it stands under it.
- [[2]] **Prefixes**: its bill prefix and ticket prefix (see below).
- [[3]] **Device**: *Paired* when a device is connected, *Not paired* when not.
- [[4]] **Settings**: *Up to date* when the device has the latest settings, *Behind* when it hasn't loaded them yet, *Never loaded* before the first connection.
- [[5]] **Pair a device**, **Unpair** and **Edit**.

## Add a terminal

1. Click **Add a terminal** in the header bar.
2. Fill in the fields:

![The Add a terminal pop-up](screens/terminals-add.png)

| Field | What to enter |
|---|---|
| Code | Short and unique, e.g. **POS-02** or **FD-01**. Letters, digits and - only. |
| Name | Where it stands, e.g. *pool bar counter* |
| Kind | **POS**, **Front desk**, **Waiter tablet** or **Kitchen or bar screen**. Front desk needs the Rooms module, and kitchen or bar screens need the kitchen screens module. |
| Outlet | The outlet it sells for |
| Receipt printer | The printer for its bills (only that outlet's receipt printers are listed) |
| Bill prefix | Exactly 3 letters or digits, unique, e.g. **B02**. Its receipts are numbered **B02-000001**, **B02-000002** … |
| Ticket prefix | 1 to 3 letters or digits, unique, e.g. **P2**, for kitchen and bar tickets |
| Cash drawer | On if a cash drawer is connected to it |
| Active | Off = the terminal is signed out and can't connect |

3. Click **Create**.

> [!IMPORTANT]
> Each terminal has its **own** bill prefix, so bill numbers never clash, even when a terminal works offline. Once a terminal has printed a receipt, its bill prefix is **fixed**: the field shows *Fixed: receipts already printed.*

If the licence allows no more terminals, you'll see **The licence allows 2 active terminals. Switch another one off, or ask your IT company for more.** Switch off a terminal you no longer use, or call your IT company.

## Pair a device

Pairing connects the real computer or tablet to the terminal you added.

1. In the terminal's row, click **Pair a device**.
2. Click **Make a code**.

![Pairing a device: the code works once, for 10 minutes](screens/terminals-pair.png)

3. A message shows the code, for example **Pairing code for POS-01: 482 913**.
4. On the device, open the POS. On its **Connect this terminal** screen, type the code within **10 minutes**.

The row now shows **Paired**, and **Last seen** shows when the device last checked in.

> [!TIP]
> A code works only once. If it expires or you make a new one, the old code stops working: just make another.

## Replace or cut off a device

When a device is lost, stolen or replaced:

1. Click **Unpair** in the terminal's row.
2. Click **Unpair** in the pop-up.

The device stops working **at once**. Then pair the new device with **Pair a device**. The terminal keeps its code, prefixes and history.

## Change a terminal

Click **Edit** in its row, change the fields and click **Save changes**. To stop using a terminal, switch **Active** off.

> [!NOTE]
> A **manager** can add and change terminals and pair devices, like an admin.
