=== Mentionbot ===
Contributors: mentiongroup
Tags: ai, ai search, seo, analytics, mentions
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See when AI assistants use your site in an answer, and when they send you visitors. A live list of new AI mentions. No cookies, no visitor tracking.

== Description ==

People now ask ChatGPT, Claude and Perplexity instead of searching. When an assistant uses your site in an answer, most analytics never show it.

Mentionbot counts the two moments that can be proven:

* **AI used your site in an answer.** Assistants like ChatGPT, Claude, Perplexity and Mistral fetch a page the moment a person asks them something. Mentionbot counts those fetches by the name the assistant announces (ChatGPT-User, Claude-User, Perplexity-User, MistralAI-User).
* **AI sent you a visitor.** When someone clicks through to your site from ChatGPT, Perplexity, Claude, Copilot, Gemini or You.com, Mentionbot counts the visit, even on cached pages.

You get a live card under Tools > Mentionbot: AI answers and AI visitors for the last 7 days, which assistants they came from, which pages they used, and the latest mentions as they land.

* Install, click Connect, done
* No cookies, nothing stored in the visitor's browser, no IP addresses sent
* Never slows pages: counting happens in the background
* Made by Mention Group

See it working: the same Mentionbot counter and @ badge run live on https://mentiongroup.com/ and https://mention.report/.

No tool can see every answer an AI writes. Mentionbot counts what can be measured on your own site, and says so.

== External services ==

This plugin connects to the Mentionbot service at mention.report, run by Mention Group, so your AI mention counts can be stored and shown. Nothing is sent until a site admin clicks Connect, and Disconnect stops it.

* When you click Connect: your site's domain and home address, a private key the plugin generates, and the email you enter (optional) are sent to https://mention.report/api/mentionbot-register. The service then requests https://yourdomain/.well-known/mentionbot.txt (or /?mentionbot_verify=1) once to confirm you own the site. If you enter an email, Mention Group may send you updates about Mentionbot.
* After connecting, each AI mention sends your domain, your key, the page path, and either the AI assistant's name or the AI site that sent the visitor to https://mention.report/api/collect. No visitor IP addresses, cookies or personal data are sent.
* When a visitor arrives from an AI answer, a small script on your page tells your own site (at /wp-json/mentionbot/v1/visit) which AI site sent them. Your site then sends the mention to the service. The visitor's browser never contacts mention.report.
* The card under Tools > Mentionbot reads your site's counts from https://mention.report/api/mentions and https://mention.report/api/pings. The card's code ships inside the plugin; no code is loaded from the service. Counts for a connected site can be read publicly by anyone who knows the domain.

Privacy policy: https://mentiongroup.com/privacy/

== Disclaimer ==

Mentionbot is provided as is, without warranty of any kind. AI assistants report their own names and visitors' browsers report where they came from, and both can be wrong, missing or faked, so counts can be incomplete or inaccurate. Mention Group is not responsible for decisions made using this data, or for any effect on your site, its performance or its search visibility. Use at your own risk.

== Installation ==

1. Upload and activate the plugin.
2. Go to Tools > Mentionbot and click Connect.

== Frequently Asked Questions ==

= Does this work with page caching? =

Visitors sent by AI are counted even on cached pages. AI assistants reading a cached page are not counted when the cache serves the page without running WordPress, so busy cached sites will see fewer AI answers than really happened.

= Does it track my visitors? =

No. Nothing is recorded about people who arrive any other way. For visitors sent by AI, only the AI site's name and the page path are counted. No cookies are set and nothing is stored in the browser.

= What does Disconnect do? =

It stops sending anything right away and discards the site key. Deleting the plugin removes its settings.

== Changelog ==

= 1.0.0 =
* First release.
