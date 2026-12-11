# Access and Visibility

## Intro

Replace the Pattern Library settings checkbox with per-domain Pattern Access and Menu Visibility controls, and make front-end behavior follow those choices the same way today’s domain-scoped option does (host from `home_url()`, including subdomains and localhost proxies).

## Acceptance Criteria

1. Remove/replace the current content on the settings page for this plugin as follows.
2. Add a heading to the settings page called Pattern Access for This Domain.
	1. It should have a radio button with three options, each on its own line.
		1. "Restrict all access to patterns" (the default).
			1. Whether a user is logged in, or the user is a public visitor who is not logged in, anyone trying to access a pattern should be redirected to the login screen.
		2. "Enable pattern access for logged-in users only".
			1. Unless a user is logged in, if they try to visit a pattern, they are redirected to the login screen.
		3. "Enable public pattern access for all site visitors".
			1. No one is redirected, everyone can access the patterns whether they are logged in or not.
3. Add a heading to the settings page called Menu Visibility for This Domain.
	1. It should have a radio button with two options.
		1. "Hide the pattern menu" (the default) — never show the pattern nav menu, even when the visitor can view a pattern (e.g. share a direct link without exposing navigation to other patterns).
		2. "Show the pattern menu to visitors who can view patterns" — show the menu only when the current visitor is allowed front-end pattern access under Pattern Access.
	2. Pattern Access and Menu Visibility are independent: e.g. public pattern access with the menu hidden is valid.
4. Ensure the plugin behavior respects the choices the administrator made for a given domain.
5. See how settings are saved on a per-domain basis currently and do the same.
	1. Ensure that subdomains are handled, e.g. I can have different settings for `dev.example.com` than `stage.example.com`.
	2. Ensure there's no reason a localhost proxy would have issues with your setup.

## Follow-Ups
