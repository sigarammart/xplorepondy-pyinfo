pyinfo.in – Xplore Pondy Events
Version: 1.0.0

PURPOSE
Displays published/upcoming events from app.xplorepondy.com on pyinfo.in. Events remain managed on Xplore Pondy; pyinfo.in only fetches and displays them.

INSTALLATION
1. In pyinfo.in WordPress Admin, open Plugins > Add New Plugin > Upload Plugin.
2. Upload pyinfo-xplore-events.zip and activate it.
3. Open Settings > Xplore Pondy Events.
4. Confirm the API URL is https://app.xplorepondy.com/wp-json/xplore/v1/events.
5. Add a shortcode to a page, post, or Elementor Shortcode widget.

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

NOTES
- The plugin requests the public Xplore Pondy endpoint /wp-json/xplore/v1/events with upcoming=true.
- Results are cached using a WordPress transient. Default cache duration is 10 minutes and can be changed in Settings.
- Event cards link to the original event page on app.xplorepondy.com. Ticketing remains on Xplore Pondy.
- This plugin does not copy events into pyinfo.in or create duplicate event posts.
- If the API response field names differ from the supported aliases, the card may omit a field; check the live API response before production rollout.
