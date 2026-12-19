pyinfo.in – Xplore Pondy Events
Version: 1.5.0

PURPOSE
Displays published/upcoming events from app.xplorepondy.com on pyinfo.in. Events remain managed on Xplore Pondy; pyinfo.in only fetches and displays them.

INSTALLATION
1. In pyinfo.in WordPress Admin, open Plugins > Add New Plugin > Upload Plugin.
2. Upload pyinfo-xplore-events.zip and activate it (or replace the existing plugin files with this release).
3. Open Settings > Xplore Pondy Events.
4. Confirm the API URL is https://xplorepondy.com/wp-json/xplore/v1/events.
5. Save settings, then use "Test API connection" on the same settings page.
6. Add a shortcode to a page, post, or Elementor Shortcode widget.

SHORTCODES
[xplore_pondy_events]
[xplore_pondy_events limit="8" columns="4" category="all" layout="grid" title="Upcoming Events in Pondicherry"]
[xplore_pondy_events limit="10" columns="3" layout="carousel"]

ATTRIBUTES
limit: 1–50; default 8
columns: 1–6; default 4
category: all (default) or the numeric Xplore Pondy event-category term ID
layout: grid (default) or carousel
title: optional heading
empty_message: optional message when no events are returned

VERSION 1.5.0
- Adds an administrator-only API connection test with HTTP, transport, and JSON diagnostics.
- Increases API request timeout to 20 seconds and limits the response body size.
- Uses a 5-minute default cache (configurable in Settings).
- Preserves the last successful event feed and serves it during temporary API failures.
- Supports category labels returned in the categories array.
- Shows detailed errors to administrators and a generic message to public visitors.
- Validates the configured API URL as HTTPS.

NOTES
- The plugin requests the public Xplore Pondy endpoint /wp-json/xplore/v1/events with upcoming=true.
- Event cards link to the original event page on app.xplorepondy.com. Ticketing remains on Xplore Pondy.
- This plugin does not copy events into pyinfo.in or create duplicate event posts.

REQUEST HEADER NOTE
- The API request uses browser-style Accept and User-Agent headers to accommodate upstream request filters that reject non-HTML client requests. The response is still parsed as JSON.

VERSION 1.5.0
- When the standard /wp-json/ endpoint returns HTTP 406, retries the same public events route through WordPress' rest_route query parameter.


VERSION 1.5.0
- Reports each request path attempted (standard REST path and rest_route fallback).
- Includes HTTP status, requested URL, Content-Type, Server, Via, and a larger response-body excerpt in administrator diagnostics.
- Distinguishes a fallback transport error from an HTTP rejection, helping identify whether the rejection occurs before WordPress handles the REST request.


VERSION 1.5.0
- Corrects the events API host to the WordPress backend at xplorepondy.com; app.xplorepondy.com is the PWA frontend.
- Automatically migrates the plugin's exact previous default API URL to the backend URL while preserving any custom API URL.


VERSION 1.5.0
- Adds a dark archive-style event card layout with portrait posters, event tags, venue/address, date/time, ticket starting price when supplied by the API, and event links.
- Adds layout="archive" and changes the default limit/columns to 24/3.

SHORTCODE
[xplore_pondy_events limit="24" columns="3" layout="archive" title="Upcoming Events in Pondicherry"]

The archive layout recreates the event-card presentation from the Xplore Pondy directory. It does not add the page's search field, date chips, category filter controls, or promotional banner.
