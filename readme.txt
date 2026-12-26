=== Malvyn Song to Screen ===
Contributors: malvyn
Tags: music video, ai video, music, video, media
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn one song and one performer photo into a finished music video (MP4) in your Media Library. Pick a style, submit, and it's made for you.

== Description ==

**Your song, on screen.**

You have the song — a demo, a finished track, something you wrote last week. What you don't have is the video. Malvyn Song to Screen closes that gap. Give it a recording of your song and one photo of your performer, pick a style, and our proprietary production engine builds a finished music video around them: scenes chosen to fit your song, your performer on screen throughout. You get one file back, delivered straight into your site's own Media Library:

* **A finished music video (MP4)** — 720p, widescreen (16:9), ready to download, post, or share.

The plugin keeps an eye on the job in the background (WP-Cron, every two minutes) and files the video as a regular Media Library attachment when it's done. A video takes minutes to make, roughly in proportion to the song — a three-minute song took about twelve minutes in our proving run.

**The honest limits, up front**

* **One performer, one photo.** The video stars the one person in your photo. There is no cast and no second performer — pick the face the song belongs to.
* **No lyric subtitles.** The finished video carries no subtitles or captions, ever. Lyrics you paste in are a production input only — they help shape the video — and they never appear as text on screen.
* **No revisions.** One job buys one render. There are no re-takes, edits, or variants — if you want a different result, that is a new job with a new charge.
* **720p at launch.** Widescreen (16:9) is the one canvas. Songs from 10 seconds to 6 minutes, up to 100 MB. Out-of-range songs are refused at the form, before any charge — not a failed job, simply not a job.

**The trust lines, in plain language**

* **Priced by the song, in credits.** The charge is 1 credit per 10 seconds of song at 720p, computed from your song's actual length and rounded up to the next 10-second block — a three-minute song (180 seconds) costs 18 credits, and one a few seconds over costs 19. No subscription, no minutes that expire at month end, and credits are good for 12 months from purchase.
* **Failed job = automatic full credit refund.** If a job fails, every credit it was charged comes back automatically. No forms, no tickets, no chasing.
* **Your finished media lives on your site.** The music video is stored in your own Media Library, under your control — uninstalling this plugin never deletes it.
* **Prepaid credits, no surprises.** Jobs draw against the prepaid credit balance on your Malvyn account. When the balance can't cover a job, nothing is charged and no job is started — the plugin shows you your balance and the shortfall instead.

**Make it yours**

The form's appearance is set in the plugin settings, not in code: accent colour, layout (standard or compact), and the action button's label (the default is "Create my video"). Place it anywhere with the Gutenberg block or the `[malvyn_song_to_screen]` shortcode — it is also the plugin's Create page in your admin. Who may create is role-based — editors and above by default, adjustable in settings, because creating spends account credits.

One Malvyn account and one credit balance serve the whole family: this plugin runs happily alongside Malvyn AI Video Generator, Malvyn AI Lip Sync and Malvyn AI Sheet Music Generator on the same site, and credits loaded for any of them spend on all of them.

Product page: https://malvyn.ai/song-to-screen/

== Installation ==

1. Upload the `malvyn-song-to-screen` folder to `/wp-content/plugins/`, or install the plugin through the WordPress plugins screen.
2. Activate the plugin.
3. Go to **Malvyn Song to Screen → Settings**, paste your API key, save, and press **Test connection** to confirm your account name and credit balance.
4. Set who may create and the design options.
5. Open **Malvyn Song to Screen → Create**, or add the **Malvyn Song to Screen** block to any page, or use the `[malvyn_song_to_screen]` shortcode.

== Frequently Asked Questions ==

= How much does a music video cost? =

1 credit per 10 seconds of song at 720p, computed from your song's actual length and rounded up to the next 10-second block: a 40-second song costs 4 credits, a three-minute song (180 seconds) costs 18, a full six-minute song costs 36 — and a song of 3 minutes and a few seconds costs 19, because the part-block counts. There is no flat fee and no subscription — short songs cost less because they are less work.

= How long are credits good for? =

Credits are good for 12 months from purchase. We email you a warning 90 days, and again 30 days, before any balance is due to lapse — an expiring balance never arrives as a surprise. Loads bought before 13 December 2026 keep the 24-month term they were bought under. Loading up is simple: a $40 first load (20 credits), then $10 increments (5 credits each) whenever you need them, with volume packs at 500 credits ($1,000) and 2,000 credits ($3,600) for heavy users.

= What do I get back? =

One finished music video: an MP4 at 720p, widescreen (16:9), delivered into your own Media Library. The video's length follows your song.

= Does the video have subtitles with the lyrics? =

No — never. The finished video carries no lyric subtitles or captions. Lyrics you paste into the form are a production input only: they help the engine shape the video's scenes, and they never appear as text on screen. We would rather tell you plainly here than let you find out from the render.

= Can I get a revision or a different take? =

No. One job buys one render — there are no re-takes, edits, or variants. If you want a different result (a different photo, a different mix of the song), that is a new job with a new charge.

= How many performers can be in the video? =

One. The video stars the one person in the one photo you provide. Choose the face the song belongs to.

= How long can a song be? =

From 10 seconds to 6 minutes, and up to 100 MB per file. Anything outside that range is refused at the form before any charge.

= How long does a video take to make? =

Minutes, roughly in proportion to the song — a three-minute song took about twelve minutes in our proving run. The plugin checks on the job in the background and files the video in your Media Library when it's ready; you don't need to keep the page open.

= What happens if a job fails? =

Its credits are refunded in full, automatically, by the service. The job list in the form and in the admin shows the failure and the refund amount — you never need to ask.

= Where are finished files stored? =

In your own site's Media Library, as regular attachments. They stay there even if you deactivate or uninstall the plugin.

= What is sent to the service? =

Your song and your performer photo are uploaded to the service when you submit — before the job runs — plus the style you picked and any lyrics you entered, so the service can check the files, work out the exact charge from your song's length, and make your video. The form explains this and asks you to tick a consent box before anything is sent; without the tick, nothing is sent. Finished files are then downloaded back to your site. See the External Services note below.

= Who can use the form? =

Signed-in users at or above the role you choose in settings — editors and above by default. Visitors who are not signed in see a sign-in notice, never the form.

= Can my visitors make their own music videos on my site? =

Not with this plugin — Malvyn Song to Screen is the creator's tool: you make videos for your own site. A companion plugin for selling music videos to your visitors is a separate product.

= Does this work alongside the other Malvyn plugins? =

Yes. The plugins are independent, share one Malvyn account and one credit balance, and can be active on the same site at the same time.

== External Services ==

This plugin connects to the Malvyn generation service (store.malvyn.ai) to make your music videos. When you submit a job, the plugin uploads your song file and your performer photo to the service over HTTPS, authenticated with your account's API key — the upload happens before the job runs, so the service can check the files and compute the exact charge from your song's length, and the service never needs to fetch anything from your site. The form explains this transfer in plain language and carries a consent checkbox that is unticked by default; the files are not sent unless you tick it. The style you picked and any lyrics you entered are sent with the job submission. The service makes the video with our proprietary production engine, reports the job's status, and provides the finished MP4, which the plugin downloads into your Media Library. The uploaded copies of your song and photo are kept only while your job runs and are then deleted. Credit balance, rates, charges, and refunds are managed by the service; the plugin displays them and never extends credit of its own.

Malvyn generation service Terms of Service: https://store.malvyn.ai/terms
Malvyn generation service Privacy Policy: https://store.malvyn.ai/privacy

== Screenshots ==

1. The creation form: the guidance column (one performer, no lyric subtitles, no revisions, the per-10-seconds price), the song and performer photo fields with their style picker, optional title and lyrics, the disclosure and consent line, and your job list below.
2. Settings and connection: paste your API key, test the connection, and see your account balance and the Song to Screen rate. Choose who may create and the design options.
3. The Jobs screen lists every music video job with its status, what was charged, what was refunded, and a link to the delivered video — failed jobs are refunded in full, automatically.
4. Finished videos are delivered into your WordPress Media Library, like any other uploads, and they stay there even if the plugin is removed.

== Changelog ==

= 1.0.0 =
* Initial release: Song to Screen as a focused, single-service plugin.
* Your song, on screen: one song and one performer photo become a finished music video (MP4, 720p, 16:9), delivered into your own Media Library.
* Gutenberg block and `[malvyn_song_to_screen]` shortcode sharing one form UI, also serving as the plugin's Create page in wp-admin, with the honest limits on the form itself: one performer, no lyric subtitles, no revisions, the 10-second to 6-minute song range, and the per-10-seconds price.
* Files are uploaded to the service before the job runs (never fetched from your site), behind a plain-language disclosure and an unticked-by-default consent box — no tick, no transfer.
* Form-side cap enforcement: out-of-range songs are refused before any upload or charge.
* WP-Cron job polling with automatic Media Library import.
* Automatic full-refund display for failed jobs.
* Owner design controls: accent colour, layout, button label.
