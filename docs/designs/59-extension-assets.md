# 59 · An extension's scripts and styles

Status: built (2026-11-09). PLAN items 362–365.

An extension's templates could already print `<script>` and `<style>` inline, and the guide's "use my points"
example did. Inline has costs: no browser caching, the same code on every page a slot is on, no reuse between a
slot and a page template, and nothing works under a nonce-based Content Security Policy. A buyer portal is a
few hundred lines of JavaScript; inline in a Twig slot it is unreadable. So an extension may carry files for the
browser, and a template says where they go.

## Decisions

**The template that needs the file is the declaration.** `{{ asset('portal.js') }}` in an extension's template
prints a deferred script tag; `asset('portal.css')` a stylesheet link; for an SVG the URL. The same node visitor
that binds `__()` to the extension binds `asset()`, so a template reaches only its own package's files, and the
name must be written as a string, so the static check can see the file is there. A declaration block (`assets {
script, style, on: [...] }`) was considered and dropped: it would have said where a file loads, which the
template already says by being rendered there.

**Files under `assets/` in the package**, `.js`, `.css` and `.svg` only, text like every other file of a package
(the editor shows them, the zip carries them, versions keep them). Images and fonts wait for binary files in
packages, which nothing needs yet. A script outside `assets/` in a zip is a tool's (`webpack.config.js`) and is
skipped, not refused.

**Served as files, not through REST.** The first time a page asks for one, the file is written under the site's
uploads, `uploads/orillacart/extensions/<id>/<name>-<hash>.<ext>`, and the web server serves it from then on
with long caching; a changed file is a new name, and the older one goes. On a network each site has its own
uploads. Routes stay JSON-only. Uninstalling removes the folder.

**Once per page, only where rendered.** A script or stylesheet is printed once however many slots ask for it,
and only on pages where a template of the extension rendered: a loyalty script does not load on the catalogue.
An SVG's URL is printed as often as asked.

**A permission, `assets: serve`.** Code in customers' browsers is something the manager grants, as `templates:
override` and `http` are. Without it, or disabled, nothing is served and the log says why. This makes explicit
what inline scripts in templates did quietly.

**What is left out.** A script on pages where the extension has no template (a tracking pixel everywhere): an
extension that wants to be on every page would need a slot every page has, which none does, by design. No
bundling, no TypeScript, no npm: the file is what runs.

**Web servers that read no `.htaccess`** (PLAN 966). The folder's rules are an allow-list for Apache; nginx and
Apache with `AllowOverride None` serve everything there, PHP included. The shop probes the folder over HTTP (a
file it did not write must be refused; its own files must come with `nosniff`, and an SVG with the no-script
policy), from a folder no extension id can name, once a day, and Site Health shows the equivalent nginx rule:
an `^~` location, so PHP's location never sees the folder, allowing only the written names and denying the rest.

**Published files follow what runs** (PLAN 967). They were written on first print and stayed: after a disable,
a version that dropped the file, `assets: scripts` withdrawn, even with the plugin deleted, they were still
served at their address. Now an extension's folder is emptied when it is enabled (the new files publish anew),
disabled or stopped, and the whole folder goes when the plugin is switched off, updated or deleted. Everything
in it can be written again from the running files, so nothing is lost.

**Only what changes what an extension serves writes its files; a page only reads them** (PLAN 978–993). At first
a page wrote a file the first time it printed it, while other requests switched extensions off and removed their
files. Four independent reviews of that found a race each time it was patched (a page writing after a switch-off,
after the plugin's own cleanup, or removing a newer version's file; a cleanup that took itself for done, or
deleted what was written since; a lock not held; a request that updates the plugin rendering without its files).
Each patch added coordination (locks, marks, start times, records of what failed), and each became the next finding.
So the design changed instead of growing:

- Enabling, switching off, stopping by failures and uninstalling an extension each, after it is saved, make its
  folder hold exactly what it serves: every file under `assets/` that may be served (scripts only with
  `assets: scripts`, an SVG as it was checked), and nothing else. Switched off, stopped or gone, that is nothing,
  and the folder goes. The folder's `.htaccess` is written and read back first: without it nothing is published
  (PLAN 997). Every missing file is written aside, and only when all are, renamed into place, so a page sees the
  old set or the new (PLAN 996); no link is followed on the way into the folder, a link put there by other means
  is refused and reported (PLAN 1001). Taking down is never held back. What could not be made right
  comes back in the answer to the enable or disable, and the admin shows it (PLAN 996).
- Switching the plugin on or updating it does that for every extension, and removes the folders of extensions
  the shop does not have, asked which under the lock (PLAN 998); the request that updates serves the files
  already. Switching it off or deleting it writes "off" in the lock and removes the folder; nothing is written
  unless the lock says exactly "on", so one left empty or half written by a full disk says off (PLAN 999), not by
  a Site Health check, its probe included (PLAN 1000), or an enable that began before (PLAN 995). The lock file
  therefore stays, even when the plugin is deleted: four bytes in the uploads.
- A page reads: it computes the file's name from the content it would serve and prints its URL when the file is
  there, or nothing, with a line in the log.
- Changes of the folder run one at a time under a lock beside it. Without the lock nothing is changed, and what
  was to be changed is reported. Under it, the extension is read anew from the database: changed since by another
  request (another state, other grants or files), the folder is left to that request's own call.
- What could not be made right (a file or folder PHP may not change, one it may list but not look into, the lock
  not had) is logged, and the Site Health check, first, makes every folder right again and names what stays.
  Nothing is kept between: the check compares the folder with what should be served, so a file the extension
  serves again is kept, and one written by nobody goes.

This costs an enable the writing of all its assets, which are few and small, and nothing else. One limit is kept
on purpose (PLAN 1002): the enable is saved before its files are written, so for the milliseconds between, a page
may print fewer of the extension's tags; what it prints is always what the extension may serve. Closing that would
need a folder per publication and a pointer the pages read, the moving parts this design removed. The files are sent
with `Cache-Control: no-cache` from the `.htaccess` and the nginx rule, so each use asks the server, which answers
304 while the file is there and 404 once it is not; a CDN is to be purged, the guide says (PLAN 980). And the rules
end their patterns with `\z`, not `$`, which in PCRE also matches before a last newline (PLAN 981).
