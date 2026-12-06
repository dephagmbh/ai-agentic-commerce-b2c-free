=== Business AI Desk - AI Agentic Commerce B2C ===
Contributors: businessaidesk
Tags: woocommerce, llms.txt, agents.md, ai, schema, robots.txt, b2c
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.0
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Make a retail WooCommerce shop discoverable to AI assistants with price-free llms.txt, llms-full.txt, agents.md, openapi.json and an A2A agent card, plus an optional bring-your-own-key product consultant.

== Description ==

AI Agentic Commerce B2C makes a retail WooCommerce shop legible to AI assistants
and shopping agents with public, machine-readable discovery documents, while
keeping price control on your own site. It ships retail defaults: public prices,
no minimum order value and no B2B-only notice.

This edition contains:

* **AI discovery** — publish dynamic discovery documents with shop information
  and public product categories:
  * `/llms.txt` — a concise index following the llmstxt.org convention.
  * `/llms-full.txt` — a fuller catalog index plus terms and policies.
  * `/agents.md` — a short guide for automated agents.
  * `/openapi.json` — an OpenAPI 3.1 description of the public endpoints.
  * `/.well-known/agent-card.json` — an A2A (Agent2Agent) discovery card so
    buying agents can find the shop.
  None of these documents contain prices or expose machine-actionable shopping
  APIs.
* **Market signals** — add configured `areaServed` and `knowsLanguage` signals to
  Organization structured data for Yoast SEO and Rank Math, with a basic fallback
  when neither is active.
* **AI crawler rules** — append allow-rules for selected AI crawlers to the
  WordPress-generated `robots.txt`. A physical `robots.txt` served directly by
  the web server is not modified.
* **Product consultant (optional, bring-your-own-key)** — let visitors ask
  product questions in natural language and get recommendations drawn from your
  real catalog, using an AI provider key you configure yourself. Off by default.

Pro feature cards shown on the settings page are informational and disabled.
This free package does not include or execute premium modules, license checks,
update clients, or remote service calls.

== Installation ==

1. Upload the `ai-agentic-commerce-b2c` ZIP through Plugins > Add New > Upload Plugin.
2. Activate the plugin. WooCommerce is required.
3. Configure it at Settings > AI Agentic Commerce.

This edition and the commercial Pro edition share the same plugin slug, so a
single install is always either the free or the Pro edition. Uploading the Pro
package replaces the free edition in place; there is no side-by-side install.

Do not activate it together with the B2B edition (or its free edition); all
editions share function names and constants, so only one may be active at a time.

== External services ==

The free core does not send data to Business AI Desk or any other external
service. The discovery documents are generated locally from public WordPress
settings and product-category names.

The optional product consultant works with your own API key (BYOK). When it is
enabled and a visitor asks a question, the question and the matching public
catalog facts are sent directly from your server to the AI provider you selected
(for example OpenAI or Anthropic), not to Business AI Desk. That provider's own
terms and privacy policy apply.

== Privacy ==

The plugin stores its configuration in the local WordPress option `aacb_settings`.
The product consultant does not set cookies and sends only the visitor's question
and matching catalog facts to your chosen AI provider. Removing the plugin through
the Plugins screen deletes this option.

== Frequently Asked Questions ==

= Does this plugin need a license key? =

No. None of the features in this package require an account, a license key, or a
connection to a license server.

= Does it show product prices to AI assistants? =

The discovery documents list shop and category information only. Product prices
are shown in the shop, and to the product consultant according to the price
visibility setting (public by default for a retail shop).

= Can I use it together with the B2B edition? =

No. All editions share the same function names and constants, so only one may be
active at a time.

= Why are AI crawler rules not visible in robots.txt? =

WordPress can filter its dynamically generated robots.txt. A physical robots.txt
served directly by your web server bypasses WordPress and must be edited
separately.

= Can I upgrade to Pro without losing settings? =

Yes. Both editions use the same plugin slug and the same `aacb_settings` option,
so uploading the Pro package over the free edition keeps your configuration.

== Changelog ==

= 1.0.0 =
* First standalone B2C Free release on the shared kernel: price-free AI discovery
  documents (`/llms.txt`, `/llms-full.txt`, `/agents.md`, `/openapi.json`,
  `/.well-known/agent-card.json`), Organization market signals, AI crawler rules
  and the optional bring-your-own-key product consultant.
