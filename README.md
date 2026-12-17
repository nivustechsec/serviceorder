# Service Order — field service orders for GLPI 11 and 12

**English** · [Português](README.pt-BR.md)

A **field service order** plugin for GLPI, for the IT team that travels to the user, the branch office or the
customer. The order comes from a ticket (or is created directly), visits are scheduled, the technician checks in
and out from the phone, records the travel and the work done, collects the signature of whoever received the
service, and the visit report (PDF) is attached to the order and to the ticket.

- Plugin key: `serviceorder` · Version: **1.0.0-rc.2** · License: GPLv3+ · Developer: NivusTec
- Compatible with **GLPI 11.x and 12.x** (PHP 8.2 to 8.5, GD extension)
- Interface in English and Brazilian Portuguese

> Version history: [CHANGELOG.md](CHANGELOG.md) (in Portuguese)

| Service order | Agenda and visit on the phone |
|---|---|
| ![Service order on the desktop](screenshots/en/service-order.png) | <img src="screenshots/en/agenda-phone.png" alt="Agenda on the phone" width="200"> <img src="screenshots/en/visit-phone.png" alt="Visit on the phone" width="200"> |
| **Preventive plan** | **Refund of the technicians** |
| ![Preventive plan](screenshots/en/preventive-plan.png) | ![Refund](screenshots/en/refund.png) |

---

## Contents

1. [What the plugin does](#what-the-plugin-does)
2. [Requirements](#requirements)
3. [Installation](#installation)
4. [First settings](#first-settings)
5. [Day-to-day use](#day-to-day-use)
6. [Customer page](#customer-page)
7. [Automatic notifications](#automatic-notifications)
8. [Automatic reminders](#automatic-reminders)
9. [Reports](#reports) and [Refund of the technicians](#refund-of-the-technicians)
10. [Rights](#rights)
11. [Upgrade](#upgrade)
12. [Uninstall](#uninstall)
13. [Where the data is stored](#where-the-data-is-stored)
14. [Troubleshooting](#troubleshooting)
15. [Development and translations](#development-and-translations)

---

## What the plugin does

| Feature | Description |
|---|---|
| Order linked to GLPI | Own number (`OS-000001`), entity, technician, group, source ticket, location and inventory asset (optional) |
| Service address | Typed in the order or taken from the GLPI location, with a button to open it in the map |
| Visits | An order can have several visits, each with date, time, planned duration and technician |
| Agenda | Visits of the day per technician, with map, call, WhatsApp and one-tap check-in; overdue visits from previous days |
| GLPI Planning | Visits in the technician's planning (with tasks and reminders), drag to reschedule and a warning when the technician is busy |
| Check-in and check-out | From the phone, with time and GPS location (optional); time on site is calculated |
| Travel | Km driven and travel time per visit |
| Expenses with receipt | Toll, parking, fuel, meal... with a picture or PDF of the receipt, taken on the phone |
| Refund of the technicians | Per technician and month: km × value of the km + expenses, with the receipts; PDF for the finance team and record of the payment |
| Visit report (PDF) | Order, times, travel, work done, parts, photos of the visit and signature; attached to the order and to the ticket |
| Signature | Whoever received the service signs on the phone screen (finger or pen), with the name |
| Stages | Open → Scheduled → In progress → On hold → Completed (or Cancelled) |
| Parts and services | What was used, with an own catalog. With **values** on: price, discount, total and quote |
| Customer approval (optional) | With values on: the customer approves or rejects the quote through a link, with name and signature |
| Customer page | Public link with status, next visit, visits done and parts; the customer types a code sent to the e-mail |
| Photos | Phone camera or gallery; before, during and after the service; visible to the customer or internal |
| Printing | A4 order and 80 mm thermal receipt, with a QR code to the customer page |
| Automatic notifications | E-mail to the customer and to the technician when the order opens, the visit is scheduled, the technician is on the way and the order is completed |
| Technician on the way | Button in the agenda and in the visit: tells the customer by e-mail (and WhatsApp) the expected arrival |
| Route of the day | Opens in Google Maps all the visits of the technician's day, in order, starting from where they are |
| Checklist per type of service | Items the technician checks in the visit (done / not applicable), with required ones that hold the check-out; printed in the PDF and in the ticket task |
| Recurring preventive visit | Plans that create the routine order and visit by themselves (every month at the branch, every 3 months on the UPS), with technician, checklist and place |
| History in the asset | **Field visits** tab in the computer, printer etc., with all the orders and visits and a warning of a recurring problem |
| Reminder | Overdue order (due date passed), to the technician and to the group |
| Reports | Visits, hours on site, km, expenses, completed orders, per technician, most used parts, next visits and overdue ones; CSV |
| WhatsApp | Button that opens the chat with the customer with the status message and the link |
| Ticket | The order is optional: a **Service order** button next to **Answer** creates the order already filled in; the **Service orders** tab only shows in a ticket that has an order |
| Customization | Logo, color, company data, order terms and receipt footer |

**Two ways of use** (plugin Settings → *Use values*):

- **Without values (internal IT):** the order records only the parts and services used, the hours and the km. There
  is no price, quote, approval or revenue on any screen.
- **With values (service to external customers):** prices, quote approved by the customer through the link, and
  revenue in the reports.

The plugin does **not** do accounting, stock control or invoicing.

---

## Requirements

- GLPI **11.x or 12.x** (from 11.0.0). The same package runs on both. It does not work on GLPI 10.
- PHP **8.2+** with the **gd** extension (already present in most GLPI installations). The **exif** extension is
  recommended: it fixes the rotation of photos taken with the phone sideways. Tested with GLPI 11.0.14 on PHP
  **8.2, 8.3, 8.4 and 8.5** (the versions GLPI 11 accepts) and with GLPI 12.0.3 on PHP 8.3 (GLPI 12 asks for
  PHP 8.3 or later).
- **Application URL** set in GLPI (see [First settings](#first-settings)): it is used in the link and in the QR
  code sent to the customer.
- **HTTPS** to record the location (GPS) at check-in and check-out: browsers only give the location to secure
  pages. Without HTTPS the check-in works and records "no GPS".
- **GLPI e-mail sending configured** (Setup → Notifications → Email followups configuration): used in the
  notifications and in the customer access code. Without e-mail, turn the code off in the plugin settings (see
  [Customer page](#customer-page)).
- For the technician to use the agenda and the check-in on the road, and for the customer to open the link, GLPI
  must be reachable from outside the network (internet or VPN).

---

## Installation

### 1. Copy the files

The plugin folder **must** be named `serviceorder` and be inside the GLPI `plugins` folder.

**From the package (.tar.bz2 or .zip):** download the file of the version from the *Releases* page of the GitHub
repository. Next to each package there is a `.sha256` file to check the download
(`sha256sum -c serviceorder-<version>.sha256`).

```bash
cd /var/www/glpi/plugins            # adjust to the path of your GLPI
tar -xjf /path/serviceorder-1.0.0-rc.2.tar.bz2     # or: unzip /path/serviceorder-1.0.0-rc.2.zip
# the resulting folder must be /var/www/glpi/plugins/serviceorder
```

**From the source code:** copy the content of the repository to `plugins/serviceorder`. The `tools/` and
`screenshots/` folders are not needed in production.

Set the owner of the files to the web server user:

```bash
chown -R www-data:www-data /var/www/glpi/plugins/serviceorder     # Debian/Ubuntu
# chown -R apache:apache /var/www/glpi/plugins/serviceorder       # RHEL/Rocky/Alma
```

**GLPI in Docker:** copy the folder to the plugins volume of the container (or use `docker cp`) and set the owner
to the user that runs PHP inside the container.

### 2. Install and activate

**From the interface:** **Setup → Plugins**, find **Service Order**, click **Install** and then **Enable**.

**From the console** (in the GLPI folder, as the web server user):

```bash
php bin/console plugin:install serviceorder -u glpi
php bin/console plugin:activate serviceorder
php bin/console cache:clear
```

(`-u` is the login of a GLPI administrator.)

The installation creates the tables, gives the default rights to the profiles (see [Rights](#rights)) and adds the
menu **Assistance → Service orders**.

### 3. Log in again

Rights are read at login. **Log out and in again** for the menu to show. If your user opens in the
**Self-Service** profile, switch to a technical or administrative profile in the avatar menu.

---

## First settings

### Application URL

**Setup → General → General setup → URL of the application**: type the address technicians and customers use to
reach GLPI, for example `https://support.yourcompany.com`. This address goes in the customer link, in the QR code
and in the WhatsApp message.

### Plugin settings

**Setup → Plugins → Service Order → Configure**, or the **Settings** shortcut in the Service orders screen.
Available to whoever can change the GLPI configuration.

| Field | Effect |
|---|---|
| Company name, tax id, address, phone, WhatsApp, e-mail, website | Header of the A4 order, of the receipt, of the visit report and of the customer page |
| Header note | Short line under the company data (e.g. opening hours) |
| Logo | A4 order, receipt (in grayscale), visit report and customer page. PNG, JPG, WEBP or GIF up to 2 MB; reduced to at most 800 × 300 px |
| Main color | Titles of the A4 order and top of the customer page |
| **Use values** | On: prices, quote, approval and revenue. Off (internal IT): only parts, hours and km |
| **Record the location (GPS)** | Asks the browser for the location at check-in and check-out. Needs HTTPS |
| **Attach the visit report** | At check-out, the PDF of the visit becomes a document of the order and of the ticket |
| **Create a task in the ticket at check-out** | On (default): done task in the order's ticket, with the time on site (see [Task in the ticket](#task-in-the-ticket)) |
| **Default visit duration** | Suggested when scheduling (default 60 minutes) |
| **Value of the km driven** | Cost of each km (company vehicle or refund to the technician). Empty or 0: the reports show only km and expenses. See [Reports](#reports) |
| Terms on the A4 order | Footer of the A4 order (optional). E.g. responsibility for the data backup |
| Footer of the 80 mm receipt | End of the thermal receipt |
| Customer page: ask for a code by e-mail | On (default): the customer only sees the order after the code sent to the order's e-mail |
| Warn when an order passes its deadline | Reminder to the technician and to the group (see [Automatic reminders](#automatic-reminders)) |

Company fields left blank use the data of the order's **entity** (Administration → Entities). The **See A4** and
**See 80 mm receipt** buttons open the last order to check the result.

> **Location is personal data.** If you turn the GPS on, tell the technical team that the position is recorded at
> the check-in and check-out of each visit and what it is used for. The browser always asks the technician for
> permission.

### Catalog of services and parts

**Assistance → Service orders → Catalog of services and parts** (also in **Setup → Dropdowns**). For each item:
name, type (service or part), unit, price (only with values on) and whether it is active. Inactive items are not
offered in the order.

### Addresses

The service address can be typed in each order or come from the GLPI **location** (**Setup → Dropdowns →
Locations**: address, town, postal code and, if you want, latitude and longitude). With latitude and longitude, the
map button goes straight to the point.

---

## Day-to-day use

### 1. Open the order

- **From a ticket:** **Service order** button in the ticket footer, next to **Answer** (on the phone, only the
  clipboard icon). Not every ticket becomes an order: the plugin never creates an order by itself, and the
  **Service orders** tab only shows in tickets that already have an order (with a button to create another).
  The button does not show in a closed ticket or in the simplified interface (Self-Service).
  The order comes with entity, location, problem (ticket description), customer (first requester), assigned
  technician and the first item linked to the ticket.
- **Directly:** **Assistance → Service orders → Add**.

Fill in:

- **Customer and place:** a GLPI user (name, phone and e-mail are copied) or name, phone with area code (used by the
  call and WhatsApp buttons), e-mail, location and/or **service address**.
- **Service:** **reported defect**, later the **technical report** (summary for the customer and the printout) and
  **internal notes** (never shown to the customer).
- **Equipment (optional):** a GLPI asset or a free description and the serial number.
- **Due date**, technician and group in charge.

When saved, the order gets the number `OS-000001`, `OS-000002`...

### 2. Schedule the visit

**Visits** tab of the order (or the **Visits** button at the top): choose **date and time**, **duration** and
**technician** and click **Schedule visit**. The order moves to **Scheduled** and the customer and the technician
get an e-mail with the date. An order can have several visits (e.g. coming back to finish the service).

To change the date or the technician, open the visit, change it and save (the notification goes out again), or drag
the visit in the [Planning](#glpi-planning). A visit can be cancelled and rescheduled; cancelled visits do not count
in the reports. When the order is completed or cancelled, its visits still scheduled are cancelled (recorded in the
history).

If the technician already has a task, reminder or another visit at the same time, GLPI shows *"The user … is busy at
the selected timeframe"* with what is in the way. It is only a warning: the visit is saved.

### 3. Technician's agenda

**Service orders → Agenda**: the visits of the day, per technician (or the whole team), with arrows to the previous
and next day. Each card shows time, order, customer, address, problem and the **Map**, **Call**, **WhatsApp**,
**Open visit** and **Check-in** buttons. Visits from previous days not finished yet show in a separate list. The
**Planning** button opens the GLPI planning.

### Route of the day

In the agenda of **one technician**, the **Route of the day** button opens Google Maps with the visits of the day
still to do (scheduled and in progress), in the order of the times. The route starts where the phone is, because
Google Maps uses the location of the device as the starting point.

- **Which addresses:** the address typed in the order. Without it, the latitude and longitude of the GLPI location;
  without them, the address of the location. Two visits in a row at the same place become one stop.
- **Visits without an address** are left out of the route and listed under the button.
- **More than 10 visits:** Google Maps accepts up to 10 stops per link, so the route is split (**Route of the day
  (stops 1 to 10)**, **(stops 11 to 20)**…). Each part starts at the last stop of the previous one.
- **Phone browser:** without the Google Maps app installed, the phone browser shows only the first 4 stops. With
  the app, or on the computer, all of them show.
- With **all technicians** chosen, the agenda asks to choose one, so routes are not mixed.

GLPI sends nothing to Google: the link only opens when the technician taps the button.

### GLPI Planning

Visits show in **Assistance → Planning** (and in *Your planning*, on the home page), in the planning of the
technician of each visit, together with ticket tasks, reminders and events.

- **"Visits" filter** in the left column: turns the visits on and off and chooses the border color.
- **Visit block**: `OS-000002 · Customer`, with visit number, status and address. Hover to see time, technician,
  phone, equipment and problem. Click to open the visit.
- **Scheduled visit**: drag to another day or time, stretch the bottom border to change the duration, or drag to
  another technician in the *Timeline Week*. The visit is rescheduled and the customer and the technician get the
  scheduled-visit notification again.
- **In progress and done**: cannot be moved. They show the real time, from check-in to check-out (at least 15
  minutes, so the block is visible). Done visits follow the *Done elements* filter.
- Cancelled visits do not show.
- Who sees: the planning follows the GLPI rules (*Planning* right: mine, my groups or all) and the user's entities;
  the visit also needs the *Service orders* right.
- The planning exports (**iCal/WebCal** and **CSV**) include the visits.

> GLPI only loads new planning types when the page opens: after installing or upgrading, open the Planning once (or
> log out and in again) for the **Visits** filter to show.

### Technician on the way

In the agenda or in the page of a **scheduled** visit, when leaving for the service:

1. Choose the expected arrival (**arrive in 10, 15, 20, 30, 45, 60, 90 or 120 min**).
2. Tap **On the way**: the customer gets the *Technician on the way* e-mail with the technician's name, the
   expected arrival and the address; the order history records the departure.
3. Or tap **On the way + WhatsApp** (shown when the order has a phone): does the same and opens WhatsApp in another
   tab with the message ready (greeting, technician, order number, expected arrival and the order link). Just tap
   send.

The card then shows **"On the way since 14:05 · arrival around 14:35"**, and the customer page shows *"Technician on
the way. Expected arrival around …"*. Running late? Choose another estimate and tap **Update arrival** (the customer
is told again). Rescheduling the visit (another date or technician) clears the "on the way"; the check-in ends it.

### 4. On site: check-in, record and check-out

1. **Check-in** (in the agenda or in the visit page): records the time and, with GPS on and HTTPS, the position of
   the device. The order moves to **In progress**.
2. During the service, in the visit page: **km driven**, **travel time**, **expenses** and the description, **work
   done** (shown to the customer and in the report) and **internal notes**. Photos go in the **Photos** tab of the
   order; parts and services used, in the **Parts and services** (or **Quote**) tab.
3. **Signature:** whoever received the service signs on the screen and types the name.
4. **Save and leave (check-out):** saves everything, the leaving time and the position. Tick **The service is
   finished: complete the order** to complete the order at the same time; leave it unticked if there will be
   another visit.

Check-in and check-out go to the order **history**, with technician, time and position (or the reason there is no
position: GPS off, page without HTTPS, permission denied, no signal in time). If the device does not answer, the
check-in goes on without a position after about 12 seconds.

### 5. Visit report

In the visit page, **Visit report (PDF)** opens the PDF with company, order, customer, address, times, time on
site, travel, problem, work done, parts, photos taken during the visit (only those visible to the customer) and the
signature. With **Attach the visit report** on, it is generated at check-out and attached to the order and to the
source ticket (**Documents** tab); the **Attach to the order and to the ticket** button attaches it again.

### Task in the ticket

With **Create a task in the ticket at check-out** on (default), the check-out of a visit of an order linked to a
ticket creates a **done task** in that ticket:

- **Duration** = time on site (check-in → check-out). It goes into the ticket duration, costs and GLPI statistics,
  without typing it again.
- **Technician** = technician of the visit. The task is private if GLPI is set to create private tasks by default
  (user preference).
- **Text:** visit and order number (with link), times on site, address, travel (km, time, expenses), work done and
  who received the service.
- Correcting later the work done, the km, the travel time, the expenses or the name of who received the service
  **updates the same task** (no new one).
- An order without a ticket does not create a task. A **closed** ticket neither: a warning shows.
- The travel time is in the text, not in the task duration.
- The task does not go to the Planning (the visit is already there), so it does not show twice.

### 6. Values, quote and approval (optional)

Only with **Use values** on:

1. **Quote** tab: choose an item of the catalog or type a description; type quantity, price and discount.
2. Change the status to **Waiting for approval** and send the link: **WhatsApp** or **Copy customer link** button.
3. The customer checks it, types the name, can sign and clicks **Approve** or **Reject**.
4. The order changes by itself: approved → **Scheduled** (if there is already a visit) or **Open**; rejected → **On
   hold**.

### 7. Completion

The order becomes **Completed** by the check-out with *complete the order* ticked or by changing the status. The
completion date is recorded and the customer gets the notification. A completed or cancelled order no longer accepts
visits or parts; change the status to reopen it.

### Checklist per type of service

To standardize the service, create a checklist for each type of service in **Service orders → Checklists** (the
same list is in **Setup → Dropdowns**). Whoever has the catalog right can create them.

- **Items:** one per line. A line starting with `*` is **required**. Example:

  ```text
  * Backup of the user's data
  * Antivirus installed and up to date
  Default printer configured
  * Computer registered in the GLPI inventory
  E-mail configured
  ```

- **In the order:** choose the checklist in the **Checklist (type of service)** field. Every new visit of that order
  comes with the items. Existing visits do not change.
- **In the visit:** the **Checklist** card shows at the top. Each item is marked **Checked**, **N/A** or
  **Pending**, with an optional note, and is saved with the visit (**Save** button or check-out). While no item has
  an answer, another checklist can be chosen or it can be removed.
- **Check-out:** only goes through when all required items are checked or marked N/A. Optional items can stay
  pending.
- **Outputs:** the checklist is printed in the visit report (PDF) and in the task created in the ticket. Correcting
  the answers after the check-out updates the task.
- The items are copied to the visit when the checklist is applied: changing the checklist later does not change
  visits that already have it.

### Recurring preventive visit

For the routine that repeats: check the branch every month, test the UPS every 3 months, change the toner every
week. Create the plan in **Service orders → Preventive plans → Add**:

| Field | What it is for |
|---|---|
| **Name** | Becomes the reported defect of the order: *Preventive visit: Monthly visit - Branch 2* |
| **Every** / **Unit** | Frequency: days, weeks or months (e.g. every 3 months) |
| **First visit** and **Time of the visit** | The next dates follow from it: every month on the 10th, every Tuesday... Starting on the 31st, shorter months use the last day |
| **Saturday and Sunday move to Monday** | On (default): a date on the weekend moves to Monday. Holidays are not considered |
| **Create the order how many days before** | Default 7: the order and the visit show in the agenda and in the Planning these days before, and the customer gets the scheduled-visit e-mail |
| **End date** | Optional: contract or period that ends; no order after it |
| **Technician**, **Group**, **Checklist**, **What to do** | Copied to each order. The checklist comes with the visit |
| **Location**, **Address**, **Customer**, **Asset of GLPI** | Place and equipment of each order |

How it works:

- The **automatic action `serviceorderpreventive`** (Setup → Automatic actions) runs every hour and creates the
  order of each date when it enters the advance period: one order per date, with the visit already scheduled.
- The top of the plan shows the **next visit**, the **day the order will be created**, the **next dates** and the
  last visit created. The **Service orders** tab of the plan lists the orders it created.
- **Create the next one now:** saves the plan and creates right away the order of the next date, without waiting
  for the advance period.
- **Pause:** set **Active** to *No*. When reactivated, the plan goes on from the next date still to come: missed
  dates do not become overdue orders.
- Changing the frequency, the date or the time recalculates the next dates, without repeating a date already
  created.
- The created order shows **Preventive plan: name** at the top, with a link to the plan, and the history records the
  plan it came from. In the list of orders, the **Preventive plan** column filters the preventive ones.
- Deleting the plan keeps the orders already created.

To test without waiting for the hour: `php front/cron.php --force serviceorderpreventive` (as the web server user,
in the GLPI folder).

### History in the asset

In assets that can be linked to tickets (computer, printer, monitor, phone...), the **Field visits** tab gathers
everything already done on that equipment. The tab only shows when the asset already had an order.

- **Summary:** total of orders, visits done, total time on site and date of the last visit.
- **Each order:** number, status, opening date, technician, ticket, reported defect, technical report and the
  visits (date, status, technician, time on site, work done and the **Report** button in PDF).
- **By serial number:** an order where the equipment was only typed, without choosing the GLPI asset, also counts
  when the serial number is the same as the asset's.
- **Recurring problem?** shows when the equipment had 2 or more orders in the last 90 days.
- **New service order for this equipment** opens an order with the asset, serial number, entity, location and the
  asset's user as customer.

Only orders of entities the user can see are included.

### Printing

| Button | Format | Content |
|---|---|---|
| Print A4 | A4 sheet | Company and logo, order data, address, problem, technical report, visits with work done and totals, parts (with values, if on), photos visible to the customer, signatures of the last visits, QR code and terms |
| Receipt 80 mm | 80 mm thermal printer | Company, order, customer, address, problem, visits, parts, QR code, signature line and footer |
| Visit report | A4 PDF | One visit (see above) |

The print page opens in a new tab; use **Print** and choose the printer. For the receipt, select 80 mm paper and
margins **none** in the browser print dialog.

### Photos

- Up to **60 photos per order**, grouped by stage (Before the service, During the service, After the service).
- Photos are **reduced in the browser** before upload (up to 1600 px), which saves mobile data, and **re-encoded on
  the server**, without GPS location or other camera data.
- **Customer sees** unticked = **internal** photo: shows only in the Photos tab, with the *Internal* label, and does
  not go to the printout, the visit report or the customer page.
- Each photo's caption, stage and visibility can be changed, or the photo removed. Clicking the thumbnail opens the
  original.

---

## Customer page

Address: `<application URL>/plugins/serviceorder/front/public.php?t=<code>`

- No GLPI account needed. The link carries the **random 48-character code** of the order; a wrong link shows
  "order not found".
- **Code by e-mail (on by default):** with the link, the customer sees only the company, the number and the status
  of the order. To see the rest, they click **Send code by e-mail**, get a 6-digit code at the e-mail of the order
  (shown masked, e.g. `ma***@ex***.com`) and type it.
  - The code is valid for **10 minutes** and only the last one sent works; **5 wrong attempts** invalidate it.
  - At most **1 code per minute** and **5 per hour** per order. The code is stored hashed (HMAC), never in plain
    text.
  - After the right code, that browser sees the order for **12 hours**.
  - Sending and using the code go to the order **history**, with the masked e-mail and the IP.
  - **Order without e-mail:** the customer sees only number and status and is told to contact the company.
  - To turn it off (the link alone is enough again): plugin Settings → **Customer page**.
- Shows: status and stages, customer, address, equipment, technician, **next visit**, problem, technical report,
  **visits done** (time, work done and who signed), parts (and the quote, with values on) and the photos marked
  **Customer sees**. It does not show internal notes, internal photos, km, expenses, GPS position, the source
  ticket or the order history.
- With values on, the customer can only answer the quote while the order is **Waiting for approval**, and only
  once.
- The page is not indexed by search engines and does not send its address to other sites.

With the code off, treat the link as a password: whoever has the link sees the order.

---

## Automatic notifications

The plugin uses the **GLPI notifications**: the templates are in **Setup → Notifications** and can be edited like
the ticket ones. The installation creates these notifications (name starting with *Service Order*):

| Event | When it fires | Who gets it |
|---|---|---|
| New service order | The order is created | Customer |
| Visit scheduled | A visit is scheduled, or its date or technician changes | Customer and technician of the visit |
| Technician on the way | The technician taps **On the way** (or **Update arrival**) | Customer |
| Quote waiting for approval | Status changes to *Waiting for approval* (with values) | Customer |
| Quote approved by the customer | The customer approves through the page | Technician and group in charge |
| Quote rejected by the customer | The customer rejects through the page | Technician and group in charge |
| Order completed | Status changes to *Completed* | Customer |
| Reminder: overdue order | See [Automatic reminders](#automatic-reminders) | Technician and group in charge |

- **Customer** is the e-mail filled in the order. They get it even without a GLPI account. Without e-mail in the
  order, the notification does not go out.
- Notifications to the customer carry the link to the customer page (which still asks for the code, if on).
- To skip an event, disable its notification. To notify other people, add recipients in the **Recipients** tab of
  the notification.
- When upgrading from a version before 0.6.0, the counter-service notifications (ready, delivered, pick-up and
  warranty) are removed.

**For the e-mails to go out**, in GLPI:

1. **Setup → Notifications**: turn on *Enable followup* and *Enable followups via email*.
2. **Setup → Notifications → Email followups configuration**: configure the SMTP server and use the test e-mail
   button.
3. The **automatic action `queuednotification`** (Setup → Automatic actions) must run. Ideally the system cron calls
   `php bin/console cron` every minute. Notifications wait in the queue (**Administration → Notification queue**)
   until this action runs.

The e-mail with the **access code** does not go through the queue: it is sent right away, through the same SMTP.

**Tags available in the templates** (use with `##` on both sides, e.g. `##serviceorder.number##`):

| Tag | Content |
|---|---|
| `serviceorder.number`, `serviceorder.status` | Number and status |
| `serviceorder.customer` | Customer name |
| `serviceorder.address`, `serviceorder.mapurl` | Service address and map link |
| `serviceorder.equipment`, `serviceorder.serial` | Equipment and serial number |
| `serviceorder.defect`, `serviceorder.diagnosis` | Reported defect and technical report |
| `serviceorder.technician` | Technician of the order |
| `serviceorder.dateopen`, `serviceorder.datedue`, `serviceorder.datedone` | Opening, due and completion dates |
| `serviceorder.visitdate`, `serviceorder.visittech`, `serviceorder.visitduration` | Date, technician and duration of the visit (scheduled-visit notification) |
| `serviceorder.eta` | Expected arrival time (technician-on-the-way notification) |
| `serviceorder.visitsdone`, `serviceorder.timeonsite`, `serviceorder.workdone` | Visits done, total time on site and work done |
| `serviceorder.quote`, `serviceorder.total` | Parts and services (and values, if on) and total |
| `serviceorder.approvalname`, `serviceorder.approvalcomment` | Who approved/rejected and the comment |
| `serviceorder.customerurl` | Link to the customer page |
| `serviceorder.url` | Link to the order inside GLPI (for the team) |
| `serviceorder.company`, `serviceorder.companyphone`, `serviceorder.companywhatsapp`, `serviceorder.companyemail`, `serviceorder.companyaddress` | Company data (plugin Settings or entity) |
| `serviceorder.daysoverdue` | Days late compared to the due date |
| `serviceorder.action` | Name of the event |

---

## Automatic reminders

One reminder, sent by the **automatic action `serviceorderreminders`** (Setup → Automatic actions), which runs every
hour between 8:00 and 20:00:

| Reminder | When | Who gets it |
|---|---|---|
| Overdue order | Due date passed and order not completed or cancelled; once per due date | Technician and group in charge |

- Turn it on or off in **plugin Settings → Automatic reminders**.
- Changing the **due date** allows a new overdue reminder.
- Each reminder sent goes to the order **history**.
- Reminders use the same path as the notifications: they need e-mail configured and the `queuednotification`
  action running (see [Automatic notifications](#automatic-notifications)).

To test without waiting for the time: `php front/cron.php --force serviceorderreminders` (as the web server user, in
the GLPI folder).

The **automatic action `serviceorderpreventive`** creates the orders of the preventive plans (see
[Recurring preventive visit](#recurring-preventive-visit)).

---

## Reports

Menu **Assistance → Service orders → Reports** (read right on orders; only the user's entities).

- **Period:** *From* and *To* dates, or the shortcuts *This month*, *Last month*, *Last 30 days* and *This year*.
- **Figures of the period:** orders opened, orders completed, average time to complete (opening → completion, in
  days), visits done, time on site (check-in → check-out), km and travel time, and expenses. With values on, also
  revenue of the completed orders and approval rate of the quotes.
- **Orders open now:** how many in each stage (regardless of the period).
- **Per technician:** orders opened and completed, visits, time on site, km and expenses (and revenue, with values).
  With the value of the km set, also **cost of the km** and **travel cost**.
- **Most used parts and services:** the 10 items most used in the orders completed in the period (by value, with
  values on; by quantity, without values).
- **Next visits (7 days)** and **Overdue** (due date passed), with links to the visit and the order.
- **Export CSV:** the orders opened or completed in the period, with address, visits, minutes on site, km, cost of
  the km, expenses and travel cost (and approval and total, with values), separated by `;` in UTF-8 (opens straight
  in Excel).

Visits count in the period by the **check-out** date; a finished visit counts at least 1 minute on site.

### Cost of the km

Set the **Value of the km driven** in the plugin settings (e.g. `1.50`). The reports then show:

- **Cost of the km** = km driven × value of the km;
- **Travel cost** = cost of the km + expenses (toll, parking etc.).

The *Travel expenses* card becomes *Travel cost*, split between km and expenses and with the current value of the
km. The per-technician table and the CSV get the *Cost of the km* and *Travel cost* columns.

**Each visit saves the value of the km at check-out.** If the value changes later, the cost of visits already
finished does not change. Visits finished before there was a value (or with a version before 0.9.0) use the current
value.

Example: value 1.50; a 10 km visit is finished (cost 15.00); the value changes to 2.00. That visit still costs
15.00, and the next ones cost 2.00 per km.

### Expenses and receipts

In the visit page, the **Expenses and receipts** card takes each travel expense:

- **Type** (toll, parking, fuel, meal, transport, lodging, other), **value**, **date** and **description**.
- **Receipt:** picture (on the phone, the camera opens right away) or PDF (electronic invoice). The picture is
  reduced and saved without location data (EXIF), like the order photos. Limit: 20 MB per picture and 10 MB per PDF.
- The receipt can be attached later (**Attach receipt**) or replaced. An expense without a receipt shows the **no
  receipt** label in the visit, in the refund and in the PDF.
- Expenses can be added after the check-out and with the order completed (the receipt often comes later). Not in a
  cancelled visit.
- The **Expenses** field of the visit record shows the sum; the visit report, the ticket task and the reports use
  that sum.
- When upgrading to 0.16.0, the expense value and note of each visit become an expense of type *Other*, without a
  receipt.

### Refund of the technicians

**Service orders → Refunds** shows, per technician and per month, the visits finished in the month (check-out
date):

| Column | Calculation |
|---|---|
| **Km** and **Km value** | Km driven × value of the km saved at the visit's check-out (see [Cost of the km](#cost-of-the-km)) |
| **Expenses** | Each expense of the visit, with a link to the receipt |
| **Total of the month** | Km value + expenses, split into **paid** and **pending** |

- **PDF for the finance team:** table of the month, totals, expenses without receipt, signature lines (technician
  and approval) and, on the following pages, the pictures of the receipts. PDF receipts are listed and opened in
  GLPI.
- **Mark as paid:** records the refund of what is pending (with a note, e.g. *bank transfer on 01/05*). From then
  on, the km of the visits and the paid expenses **can no longer be changed or removed**. Each payment has its own
  PDF, only with what it paid.
- **An expense added later** to a visit already paid stays pending and goes into a new payment.
- **Undo** a payment puts its visits and expenses back to pending.
- Who sees: with the **Refund of the technicians → See all technicians** right, all technicians; without it, each
  technician sees only their own refund. **Mark as paid** and **Undo** need the *Mark as paid* right.

---

## Rights

In **Administration → Profiles → (profile) → Service orders tab** (only in profiles of the standard interface;
Self-Service has no access to orders):

| Right | Controls |
|---|---|
| **Service orders** (`plugin_serviceorder`) | Read, create, update, delete and purge orders, visits (schedule, check-in, check-out), parts and services, photos and preventive plans |
| **Catalog of services and parts** (`plugin_serviceorder_catalog`) | Read and maintain the catalog |
| **Refund of the technicians** (`plugin_serviceorder_refund`) | *See all technicians* in the refund page and *Mark as paid* (and undo). Without it, the technician sees only their own refund. At installation, it is on in the profiles that can change the configuration |

Rights given at the **first installation** (after that, the plugin does not change what you adjusted):

| Profiles | Service orders | Catalog |
|---|---|---|
| Can change the GLPI configuration (e.g. Super-Admin) | All | All |
| Can update tickets (e.g. Admin, Technician, Hotliner, Supervisor) | Read, create, update | Read |
| Others (Self-Service, Observer, Read-Only) | None | None |

The plugin **Settings** screen needs the right to change the GLPI configuration.

---

## Upgrade

1. **Back up** the GLPI database and the `files/_plugins/serviceorder` folder (logo, photos and receipts).
2. Replace the `plugins/serviceorder` folder with the new version (keep the folder name).
   If PHP uses **OPcache without revalidating files** (`opcache.validate_timestamps=0`, common in production
   PHP-FPM and in GLPI Docker images), **reload PHP** after copying (`systemctl reload php-fpm` or restart the
   container). Otherwise GLPI keeps reading the old version, disables the plugin and its pages return *404* until
   PHP is reloaded.
3. In **Setup → Plugins**, click **Upgrade** on Service Order and then **Enable**. From the console:

   ```bash
   php bin/console plugin:install serviceorder -u glpi --force
   php bin/console plugin:activate serviceorder
   php bin/console cache:clear
   ```

The upgrade only creates what is missing (new tables and rights). Existing orders, catalog, photos, settings and
rights are kept. The database changes of each version are listed in [README.pt-BR.md](README.pt-BR.md#atualização)
and in the [CHANGELOG](CHANGELOG.md).

**1.0.0-rc.1 and 1.0.0-rc.2:** no database change.

---

## Uninstall

**Setup → Plugins → Service Order → Uninstall.**

> ⚠️ Uninstalling **permanently deletes** all service orders, visits, parts and services, the catalog, the photos,
> the receipts, the logo, the plugin settings, the order history and the profile rights. Back up first. To only
> turn the plugin off without losing data, use **Disable**.

The automatic actions, the notifications and their templates, the list columns and the saved searches of the plugin
are removed too. The visit reports already created **stay**: they are GLPI documents and may be attached to tickets
(**Management → Documents**).

---

## Where the data is stored

| Data | Place |
|---|---|
| Service orders | Table `glpi_plugin_serviceorder_serviceorders` |
| Visits (agenda, check-in/out, GPS, travel, signature) | Table `glpi_plugin_serviceorder_visits` |
| Preventive plans | Table `glpi_plugin_serviceorder_preventives`; the order keeps the plan in `plugin_serviceorder_preventives_id` |
| Checklists and visit answers | Tables `glpi_plugin_serviceorder_checklists` and `glpi_plugin_serviceorder_visitchecks` |
| Parts and services / quote lines | Table `glpi_plugin_serviceorder_serviceorderitems` |
| Visit reports (PDF) | GLPI documents (`files/data-documents/PDF/`), linked to the order and to the ticket |
| Catalog | Table `glpi_plugin_serviceorder_catalogitems` |
| Photos (record) | Table `glpi_plugin_serviceorder_photos` |
| Photos (JPEG files) | `files/_plugins/serviceorder/photos/<order id>/` |
| Expenses and refunds | Tables `glpi_plugin_serviceorder_expenses` and `glpi_plugin_serviceorder_refunds` |
| Receipts (JPEG or PDF) | `files/_plugins/serviceorder/receipts/<visit id>/` |
| Logo | `files/_plugins/serviceorder/logo.png` |
| Settings | Table `glpi_configs`, context `plugin:serviceorder` |
| Access codes | Table `glpi_plugin_serviceorder_accesscodes` (only the HMAC of the code, validity, attempts and IP) |
| Signatures | In the visit (and, with values, in the order approval): validated PNG image; not in the history |
| History | Standard GLPI history (History tab of the order) |

The `files/` folder is the GLPI data folder (`GLPI_VAR_DIR`, by default `/var/lib/glpi/files` in packages and Docker
images). Photos, receipts and logo are **outside** the public folder of the web server and are only served by the
plugin itself, with a rights check (team) or the order code (customer, only visible photos). Include this folder in
the backup.

---

## Troubleshooting

| Symptom | Likely cause and fix |
|---|---|
| The **Service orders** menu does not show | Rights are read at login: log out and in again. Check that the active profile has the *Service orders* right and is not Self-Service |
| On the phone, the item is not in the **Assistance** menu | Scroll the menu list. Custom themes that limit the menu height can hide the last item |
| The plugin shows in another language | The user's language is not English or Portuguese: GLPI then uses the translation of the GLPI default language. Clear the cache after upgrading: `php bin/console cache:clear` |
| Customer link or QR code with a wrong address | Set **URL of the application** in Setup → General |
| The customer cannot open the link | GLPI is not reachable from outside the company network. Publish GLPI (with HTTPS) or use a VPN |
| Notifications do not arrive | Check that notifications and e-mail are on, that the order has the customer e-mail and that the `queuednotification` automatic action runs (see [Automatic notifications](#automatic-notifications)). The queue is in Administration → Notification queue |
| The overdue reminder does not go out | Check that the `serviceorderreminders` automatic action is *Scheduled* and running (Setup → Automatic actions → Logs tab), that the reminder is on in the plugin settings and that the order has a technician or group with e-mail |
| Check-in records "no GPS: the browser only gives the location over HTTPS" | GLPI is on `http://`. Publish it with HTTPS (certificate) or turn the GPS off in the settings |
| Check-in records "location denied" | The technician denied the permission. On the phone: browser settings → Site permissions → Location → Allow |
| The task did not show in the ticket | Check that *Create a task in the ticket at check-out* is on, that the order has a ticket and that the ticket is not closed. If the profile does not see private tasks, the task may be private (user preference) |
| The visit report was not attached | Check that *Attach the visit report* is on and that the user can create documents. Use **Attach to the order and to the ticket** in the visit page; errors go to `files/_log/php-errors.log` |
| I cannot schedule or check in | The order is **Completed** or **Cancelled**: change the status to reopen it |
| A ticket or asset was not linked to the order ("you cannot see it") | The user has no access to that ticket or asset (another entity). Link one the user can see, or ask someone with access |
| Visits do not show in the Planning | Check the **Visits** filter (ticked), that the planning of the visit's technician is in the *Plannings* list and that the profile has the *Planning* and *Service orders* rights. After upgrading, log out and in again |
| I cannot drag the visit in the Planning | Only **scheduled** visits move; in progress, done and visits of completed or cancelled orders are locked |
| Warning "is busy at the selected timeframe" | The technician has another task, reminder or visit at that time. It is only a warning: check the Planning and adjust if needed |
| No prices, quote or approval show | *Use values* is off (internal IT mode). Turn it on in the plugin settings |
| The list of orders shows only the Number column | Installation before 0.4.0: reinstall/upgrade the plugin or choose the columns in the columns icon of the list |
| The customer does not get the code | Check GLPI e-mail sending (Setup → Notifications → test button) and the customer's spam folder. Sending errors go to `files/_log/mail-error.log` |
| "This order has no e-mail" | Fill in the customer e-mail in the order (or choose the GLPI user, which brings the e-mail) |
| The **WhatsApp** button does not show | Type the customer phone with area code in the order |
| Phone photos show sideways | Enable the PHP **exif** extension on the server |
| After upgrading, the plugin is disabled and the pages return 404 | OPcache still has the old files. Reload PHP (`systemctl reload php-fpm` or restart the container), then **Upgrade** and **Enable** again |
| Error when uploading big photos without JavaScript | Raise PHP `upload_max_filesize` and `post_max_size` (the browser normally reduces the photos before upload) |
| Parts and services cannot be changed | The order is **Completed** or **Cancelled**: the lines are locked |
| A visit is not in the **Route of the day** | The order has no address and no location with address or coordinates. Fill in the order address |
| The route of the day shows only 4 stops on the phone | It is a Google Maps limit in the phone browser. Install the Google Maps app, or open it on the computer |
| "Check-out not done: there are required checklist items pending" | Mark the listed items as **Checked** or **N/A** in the Checklist card of the visit |
| The preventive plan did not create the order | Check that the plan is **Active**, that the next date is already within the advance period and that the `serviceorderpreventive` action runs (Setup → Automatic actions). The top of the plan shows the day the order will be created |
| Receipt refused | Send a JPG, PNG or WEBP picture (up to 20 MB) or a PDF (up to 10 MB). The expense is saved; attach the receipt later |
| I cannot change the km or remove an expense | They were already refunded to the technician. Whoever has *Mark as paid* can **Undo** the payment in Refunds |
| The technician sees only their own refund | That is the default. To see all, give the *Refund of the technicians → See all technicians* right in the profile |
| Preventive plan **Ended** | The next date is after the **End date**. Clear or change the end date |
| No option to choose a checklist in the visit | The visit already has a checklist with an answered item, or is finished, or there is no active checklist in the entity |

PHP errors go to `files/_log/php-errors.log` of GLPI.

---

## Development and translations

Structure:

```
serviceorder/
├── setup.php            # registration, version, requirements and hooks
├── hook.php             # install, upgrade and uninstall
├── src/                 # classes (GlpiPlugin\Serviceorder\...)
├── front/               # pages (forms, visits, agenda, reports, printing, customer page, photos, settings)
├── templates/           # Twig screens
├── public/              # CSS and JavaScript
├── locales/             # translations (.pot, .po, .mo)
├── screenshots/         # pictures used in the READMEs (not in the package)
├── pics/                # plugin logo (not in the package)
├── serviceorder.xml     # description for the GLPI plugins catalog (not in the package)
└── tools/
    ├── i18n.py          # builds the translation files
    ├── check-version.sh # checks the version in the READMEs and the CHANGELOG
    ├── build-release.sh # builds the distribution package from the version tag
    └── deploy-lab.sh    # publishes to the test GLPI (runs check-version first)
```

**Translations:** the texts in the code are in English with the `serviceorder` domain. The Portuguese
translations are in the dictionary of `tools/i18n.py`. After creating or changing texts:

```bash
python tools/i18n.py      # builds locales/serviceorder.pot, pt_BR.po, pt_BR.mo, en_GB.mo and en_US.mo (no gettext needed)
```

The script lists the sentences without translation. For another language, open `locales/serviceorder.pot` in a
translation editor (Poedit, for example) and save it as `locales/<language>.po` and `.mo`. `en_GB.mo` and
`en_US.mo` have no translations (the code is already in English) but must exist: without them, GLPI shows an
English user the translation of the GLPI default language.

**Version:** the `PLUGIN_SERVICEORDER_VERSION` constant in `setup.php`. Raise it for each published change (GLPI
only reads name, author and version again when it changes) and record it in the [CHANGELOG.md](CHANGELOG.md).
Rule: only fixes → last number (0.3.0 → 0.3.1); new feature → middle number, resetting the last one (0.3.1 →
0.4.0); breaking change → first number, from 1.0.0 on.

For each new version, also update the **header** of both READMEs (*Version: …* and *Versão: …*), the **install
command** (`serviceorder-<version>.tar.bz2`), the first CHANGELOG entry and a new `<version>` in `serviceorder.xml`
(number, GLPI compatibility and link to the package of the Release). A change in the text of one README also
goes to the other ([README.pt-BR.md](README.pt-BR.md) in Portuguese). `sh tools/check-version.sh` checks all of
them and `deploy-lab.sh` does not publish while one is out of date.

**GLPI 11 and 12:** one package serves both, and `src/Compat.php` holds the differences.
- **Typed properties.** GLPI 12 types the inherited properties (`$rightname`, `$itemtype`, `$items_id`,
  `$dohistory`, `$history_blacklist`) and GLPI 11 forbids the types. So they are not declared in the class:
  each class extends a small `<Class>Base`, declared at the top of its own file in the form the running GLPI
  expects.
- **CSRF token.** A form puts it with `{{ include('@serviceorder/csrf.html.twig') }}`. It is sent only to
  GLPI 11, because GLPI 12 checks the browser headers.
- **Testing.** Test every change on both versions.

**Release package:** after the commit and the version tag (`git tag -a X.Y.Z -m "Service Order X.Y.Z"`):

```bash
sh tools/build-release.sh                                   # builds dist/serviceorder-X.Y.Z.tar.bz2, .zip, .sha256 and notas-X.Y.Z.md
PKG=dist/serviceorder-X.Y.Z.tar.bz2 HOST=... CT=... DB=... sh tools/deploy-lab.sh  # installs the package itself in a test GLPI (Docker over SSH)
gh release create X.Y.Z dist/serviceorder-X.Y.Z.* --title "Service Order X.Y.Z" --notes-file dist/notas-X.Y.Z.md
```

The package only has what is in the tag (nothing uncommitted), inside the `serviceorder/` folder, without `tools/`,
`screenshots/` and the git files (marked `export-ignore` in `.gitattributes`). The script checks the tag version,
the required files and that nothing of development got in. While the version is 0.x or *-rc*, publish the Release
as a pre-release (`--prerelease`).

---

## License

GPLv3 or later. Copyright (C) 2026 NivusTec.
