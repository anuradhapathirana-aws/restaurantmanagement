---
title: Printers
summary: Add the kitchen, bar and receipt printers, on the network or connected to a Windows computer.
part: Set up the system
order: 220
icon: heroicon-o-printer
roles: [admin]
feature: F0
screen: App\Core\Filament\Resources\Printers\PrinterResource
---

Add every printer the POS prints to: the **kitchen** and **bar** ticket printers, the **receipt** printers at the tills, and a **report** printer if you have one.

Open it from the menu: **Settings → Printers**.

![The list of printers](screens/printers-list.png)

- [[1]] **Purpose**: kitchen and bar tickets, bills and receipts, or reports.
- [[2]] **Address**: the printer's IP address and port, or its Windows name. Click it to copy it.
- [[3]] **Last error**: when the printer last failed to print. *None* is good.

## Add a printer

1. Click **Add a printer** in the header bar.
2. Fill in the fields:

![Adding a network printer](screens/printers-add.png)

| Field | What to enter |
|---|---|
| Name | e.g. *Kitchen printer* |
| Outlet | The outlet the printer is in |
| Purpose | **Kitchen and bar tickets**, **Bills and receipts** or **Reports** |
| Connection | **Network (TCP 9100)** for a printer with a network cable, or **Windows printer (USB)** for one plugged into the till |
| IP address | The printer's fixed IP address, e.g. **192.168.1.51** (network printers) |
| Port | Usually **9100** (network printers) |
| Windows printer name | The name in Windows **Settings → Printers** (USB printers; replaces IP address and port) |
| Paper width | **80 mm** (most printers) or **58 mm** |

3. Click **Create**.

> [!IMPORTANT]
> Give each network printer a **fixed IP address** (ask your IT company). If its address changes, the POS can't find it and tickets won't print.

> [!TIP]
> To link a receipt printer to a till, edit the terminal and pick it under **Receipt printer** ([Terminals](terminals.md)).

## When a printer shows an error

If **Last error** shows a time, or the dashboard's **Printers** card is red:

1. Check the printer is switched on, has paper, and its lid is closed.
2. Check its network cable (or USB cable).
3. Check the **IP address** here matches the one the printer prints on its self-test page.

If it still fails, call your IT company.
