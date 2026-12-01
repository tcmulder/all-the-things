# Use REST

## Intro

Currently, the menu list is populated on the server via PHP. However, often I add a new pattern and then need to refresh the page in order for the menu to be aware of it. So, instead, we will use JavaScript and the WordPress REST API.

The combobox input, Edit link, and “All the Things” link stay server-rendered. Only the pattern `<ul>` options move to JS.

## Acceptance Criteria

1. Removed the current PHP list.
2. Just outputs "Loading..." as a single list item till activation.
3. On activation of the search menu, uses the REST API to get the patterns and list links to them.
	1. Each pattern URL appends the `hide-things` query arg (same as today’s PHP list).
	2. On close of the search menu, leaves these items in place, sort of like a cache.
	3. On reactivation of the menu, shows the "cached" list but immediately refreshes it with a new REST API request.
4. If the REST call fails or returns no patterns, the list shows "No things."

## Follow-Ups
