# Auto Repair Shop

A small PHP application for auto shop scheduling and repair tracking. The owner reviews requests, mechanics update assigned jobs, and customers follow their own appointments. PHP renders the pages and enforces the booking rules. Tailwind and FullCalendar are served locally with the app.

## Run locally

1. Create a MariaDB or MySQL database called `autoshop` and import `database/schema.sql`. The schema includes five example services, two bays, and shop hours of 8 AM–5 PM, Monday through Saturday (Philippine time). Edit those seed values to match the actual shop.
2. Copy `config.example.php` to `public/config.local.php` and fill in the database credentials and a random `setup_key`. Generate a key with `php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'`. Keep this file out of Git. PHP 8.2+ with `mysqli` and `mbstring` is required.
3. Run `npm ci` and `npm run build` from the project root. Use `npm run dev` while editing the stylesheet or PHP views.
4. Run `php -d opcache.enable_cli=0 -S 127.0.0.1:8000 -t public`, then open [the owner setup page](http://127.0.0.1:8000/index.php?setup=1). Enter the setup key and create your owner account. Clear the setup key afterward. The page closes automatically once an owner exists.

## Try the full flow

1. As owner, add a mechanic under **Accounts**. Register a separate customer account from the sign-in page.
2. As the customer, request **Engine repair** at 4 PM on a future working day. New requests start with a two-hour estimate.
3. As the owner, open the pending request and edit its estimated duration if needed. The shop checks the entered duration against availability and closing time. Choose an available time to confirm, or propose one for the customer to accept.
4. As the mechanic, open the assigned job and step through inspection, diagnosis, repair, and completion. Visit the same appointment as the customer to see the result. The owner’s Overview shows live capacity and daily, weekly, or monthly totals.

Scheduling assumes one active mechanic and one bay per vehicle. Wait estimates search up to seven calendar days in 15-minute increments. Booking utilization compares booked minutes to the nominal capacity configured for that period. These estimates depend on the jobs and durations recorded at the shop.

## Deploy to Render and Vercel

Render runs the PHP application in Docker. Vercel can serve the same application at a second URL by forwarding requests to Render. Deploy Render first. Both URLs use the same hosted shop database. To use a single public URL, you can stop after Render.

### 1. Prepare Supabase

1. Create a Supabase project. In **SQL Editor**, run [database/supabase.sql](database/supabase.sql) once. It creates the private `autoshop` schema and seeds shop settings, services, and bays. Use the existing MySQL schema only for local MySQL/MariaDB or InfinityFree installs.
2. In Supabase, open **Connect → Session pooler** and copy the host, database, port, and username. Use the database password you chose for the project. The session pooler works over IPv4 and supports the app's prepared statements and session settings. [Supabase connection guide](https://supabase.com/docs/guides/database/connecting-to-postgres)
3. Keep `autoshop` out of the Supabase Data API's exposed schemas. On a project dedicated to this app, you can also disable the Data API. PHP connects directly to the database and handles owner, mechanic, and customer sign-in. [Supabase Data API settings](https://supabase.com/docs/guides/api/securing-your-api#disable-the-data-api)

### 2. Deploy the PHP app on Render

1. Push the project to a Git repository and connect it to Render. Create a **Blueprint** from the repository to use [render.yaml](render.yaml), or create a **Docker Web Service** with the repository root as its build context and `/health.php` as the health check path. [Docker on Render](https://render.com/docs/docker)
2. Set these Render environment variables. The Blueprint supplies the PostgreSQL defaults and prompts for the pooler hostname, username, database password, and setup key.

   | Variable | Value |
   | --- | --- |
   | `SHOP_DB_DRIVER` | `pgsql` |
   | `SHOP_DB_HOST` | Host from Supabase's **Session pooler** connection details |
   | `SHOP_DB_PORT` | `5432` |
   | `SHOP_DB_NAME` | `postgres` |
   | `SHOP_DB_USER` | Pooler username, usually `postgres.PROJECT_REF` |
   | `SHOP_DB_PASSWORD` | Supabase database password |
   | `SHOP_DB_SSL` | `1` for hostname-verified TLS |
   | `SHOP_DB_SSL_CA` | Optional if the endpoint is trusted by the container's system CA bundle. If the Supabase connection instructions specify a CA file, add that certificate as a Render secret file and point this variable to it, e.g. `/etc/secrets/supabase-ca.crt`. [Supabase SSL instructions](https://supabase.com/docs/guides/platform/ssl-enforcement) |
   | `SHOP_SETUP_KEY` | A fresh random setup key, for example from `php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'` |
   | `SHOP_SECURE_COOKIES` | `1` for the HTTPS deployment |

3. Deploy and open `https://YOUR-SERVICE.onrender.com/health.php`. A ready app returns `ok`. Then visit `/index.php?setup=1` on the Render URL and create the owner using your setup key. Remove `SHOP_SETUP_KEY` from Render after setup. The Supabase schema starts with sample shop settings only. Existing MySQL accounts and appointments would need a separate data migration.

The Blueprint uses a free Render web service for an initial demo. It can sleep or restart, so PHP sessions may require signing in again. Appointment data persists in the hosted database. [Render free service limits](https://render.com/docs/free)

### 3. Add the Vercel URL

1. Import the same Git repository into Vercel. Keep the **Root Directory** at the repository root and use the **Other** preset. Leave the build and output settings to the included configuration, which serves only the Vercel routing project's static fallback page.
2. Add `RENDER_ORIGIN` as a Vercel environment variable for each environment you deploy. Use the actual Render URL, such as `https://YOUR-SERVICE.onrender.com`, with no path. [Vercel environment variables](https://vercel.com/docs/environment-variables)
3. Deploy using [the included project configuration](vercel.mjs). Vercel forwards the app, calendar requests, and assets to Render. The two URLs have separate browser sessions, so sign in again if you switch domains. [Vercel external rewrites](https://vercel.com/docs/routing/rewrites)

Before sharing the chosen URL, test `/health.php`, sign-in, a sample appointment, the owner calendar, and sign-out on that URL. Keep database credentials and setup keys out of Git and Vercel.

## Deploy to InfinityFree

1. In the hosting account’s **MySQL Databases** panel, create an empty database. Open **phpMyAdmin**, select that database, and import `database/schema.sql`. This starts you with the standard services, bays, and hours. Create your owner and mechanic accounts on the hosted app.
2. Extract `release/auto-repair-shop-htdocs.zip` locally and upload the extracted contents to the domain’s `htdocs/`, including both `.htaccess` files. The bundle already contains the compiled CSS and calendar assets. To build from source instead, run `npm ci` and `npm run build`, then upload the contents of `public/` except any development `config.local.php`. [InfinityFree FTP guide](https://forum.infinityfree.com/t/how-to-upload-files-with-ftp/49306)
3. Copy `config.example.php` as `config.local.php`. Fill in the database host, full prefixed database name, username, and password from **MySQL Details**, then upload the file to `htdocs/`. Generate a fresh setup key with `php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'` and use it as `setup_key`. [Where to find the database credentials](https://forum.infinityfree.com/t/common-mysql-connection-errors/49338/2)
4. Open `https://YOUR-DOMAIN/index.php?setup=1`, enter the setup key, and create your owner account with a new password. Clear the key in the hosted config afterward. Sign in, add mechanics under **Accounts**, and try one test appointment before sharing the link. [InfinityFree HTTPS setup](https://forum.infinityfree.com/t/why-ssl-doesnt-work-on-www-subdomains-and-other-free-subdomain-ssl-issues/116209/1)

`public/assets/fullcalendar/` contains FullCalendar Standard 7.1.5 and its Classic theme from the [official release ZIP](https://github.com/fullcalendar/fullcalendar/releases/download/v7.1.5/fullcalendar-7.1.5.zip). The included license applies to those files.
