# Vidora AI

An AI video and image studio: realistic video (Seedance 2.5, Kling 3/4, Wan 3.0, MiniMax H3), images (Nano Banana Pro / 2.1 / 3, GPT Image 2, FLUX), photo editing, background removal, voiceover and music. It has user accounts, 150 free credits per day, an admin panel, and a credit system ready for payments.

Built with PHP 8.1+, MySQL (or SQLite) and plain HTML, CSS and JavaScript. No framework, so it runs on almost any host.

## How generation works

Every AI model runs through **fal.ai** with one API key. You pay fal for what your users generate; your users spend credits. Set your credit prices in **Admin → Models and prices** so your plans cover your fal costs (approximate fal prices in November 2026: Kling 3 Pro about $0.11 per second, Seedance 2.5 about $0.47 per second; check each model’s fal page for current prices).

If a generation fails, the user's credits are refunded automatically.

## Set up on your own PHP host

1. **Get a fal.ai key.** Sign up at fal.ai, add billing credit, and create a key at fal.ai/dashboard/keys.
2. **Upload the files** to your host. Point the domain's web root at the `public/` folder.
   On shared hosting where you can't change the web root, upload everything and keep `.htaccess` at the top level; it routes requests into `public/` and blocks `src/`, `storage/` and `.env`.
3. **Create a MySQL database** and user in your hosting panel.
4. **Copy `.env.example` to `.env`** and fill it in:
   - `ADMIN_EMAILS` — your email. The account that signs up with it becomes the admin.
   - `DB_DSN`, `DB_USER`, `DB_PASS` — your database.
   - `FAL_KEY` — your fal key.
   - `APP_TIMEZONE` — when free credits refill.
5. **Open your site and sign up with your admin email.** Tables are created automatically on the first visit.
6. Make sure `public/media/` and `storage/` are writable by PHP (finished files are saved in `public/media/` so links never expire).

### Try it locally first (free, no key needed)

```bash
cp .env.example .env          # set FAL_MOCK=1 and DB_DSN="sqlite:storage/app.sqlite" (use the full path)
php -S localhost:8000 -t public router.php
```

With `FAL_MOCK=1`, generations return a sample image and cost nothing, so you can test sign-up, credits and the admin panel.

## Deploy free with GitHub + Render + Supabase

1. **Database (Supabase):** create a project, then copy the *Session pooler* connection string from **Connect** (it looks like `postgresql://postgres.xxxx:PASSWORD@aws-0-us-west-1.pooler.supabase.com:5432/postgres`).
2. **Website (Render):** at render.com, choose **New → Blueprint**, connect this GitHub repository, and fill in:
   - `DATABASE_URL` — the Supabase connection string
   - `FAL_KEY` — your fal.ai key
   - `ADMIN_EMAILS` — your email
3. Render builds the site from the `Dockerfile` and gives you a link like `https://vidora-ai.onrender.com`. Every push to GitHub redeploys it.
4. Open the link and sign up with your admin email.

The free Render plan sleeps after about 15 minutes without visitors; the next visit takes about a minute to wake it. The paid Starter plan (about $7/month) stays awake. Files on the free plan don't persist, so `SAVE_MEDIA` is `0` there and results link to fal.ai's copies.

## Logins

- **Users** sign up at `/signup.php` and log in at `/login.php`.
- **Admin** logs in at `/login.php?as=admin` and lands on `/admin.php`. Admins have unlimited credits. You can make other users admins from the Users page.

## Credits

- Every user gets the daily free amount (default 150) each day; it refills at midnight and doesn't roll over.
- Bonus credits you give in the admin panel never expire and are used after the daily credits.
- Change the daily amount any time in **Admin → Settings**.

## Admin panel

- **Overview** — users, activity and credits spent today, and whether your fal key is set.
- **Users and credits** — search users, give credits, make unlimited, refill today, change role, suspend.
- **Models and prices** — change a model's fal endpoint, credit price, on/off, and input settings. When fal launches or renames a model, update it here without touching code.
- **Generations** — the latest 100 generations across all users, with errors.
- **Settings** — daily free credits.

### Model input settings (params JSON)

Models differ slightly in what they accept. Each model's `params` controls what is sent:

| Key | Meaning |
| --- | --- |
| `aspects` | Aspect ratios offered; sent as `aspect_ratio` |
| `durations` | Clip lengths in seconds; sent as `duration` |
| `duration_type` | `"string"` (e.g. `"5"`) or `"int"` (e.g. `5`) |
| `per_seconds` | The credit price covers this many seconds; longer clips cost more |
| `image_field` | Input name for an uploaded image (`image_url`, or `image_urls`) |
| `image_list` | `true` if the image input is a list |
| `prompt_field` | Input name for the prompt (`text` for voiceover; empty for background removal) |
| `defaults` | Extra inputs always sent, e.g. `{"generate_audio": true}` |

If a model returns an error such as "field required" or "unexpected field", open that model's API page on fal.ai and adjust its params here.

## Payments (next step)

Credits are already tracked per user in the `credit_tx` table, and the pricing page has Creator and Studio plans marked "coming soon". Connecting Stripe means adding a checkout page and a webhook that calls `grant_credits($userId, $amount, 'purchase')`.

## Security notes

- Passwords are hashed with PHP's `password_hash`; forms use CSRF tokens; login has attempt limits.
- Keep `.env` out of the web root (it is when the web root is `public/`).
- Use HTTPS in production.
