# Holiday Lights: front end held out of the build

Written 2026-12-24 (Michael: the section is hidden until 2027-09-01, when it is looked at again as a Halloween version; until then nothing public shows that it exists, in a menu or in code that is served). Everything in this folder is outside `resources/`, so Vite does not bundle it and no public file contains it. The PHP side (controllers, models, routes, mail, the `holiday:sync` command, the `holiday_submissions` table and its rows) stays in the app: it is not served, and its routes answer 404 while `services.holiday_lights.enabled` is false in `config/services.php`.

## What is here

| Folder or file | Goes back to |
|---|---|
| `js/pages/holiday-lights/` (`index.tsx`, `add.tsx`) | `resources/js/pages/holiday-lights/` |
| `js/pages/holiday-admin/` (`index.tsx`, `edit.tsx`) | `resources/js/pages/holiday-admin/` |
| `js/components/holiday/fields.tsx` | `resources/js/components/holiday/` |
| `js/lib/mrv/holiday.ts`, `holiday-form.ts`, `holiday.test.ts` | `resources/js/lib/mrv/` |
| `css/holiday-public.css` | inside `.mrv-site { ... }` in `resources/css/mrv-port.css`, after the Site notice rules and before the `.form-section` rules |
| `css/holiday-review.css` | the end of `resources/css/app.css` |

## To bring it back (a new season, or the Halloween version)

1. Add `"holiday"` back to `resources/content/menu-pages.json` (after `"lead"`). Move the files back to the folders in the table (`git mv`), and paste the two CSS files in the places named.
2. `resources/js/components/mrv/navigation.ts`, in the Attractions group after Farmers Markets: `{ id: 'holiday', label: 'Holiday Lights', ready: true, route: 'holiday.index' },`
3. `resources/js/lib/nav.ts`: add `'holiday'` back to the `WaitingCounts` key list, import `Lightbulb` from `lucide-react`, and add in the Listings group after Art: `staff && { title: 'Holiday Lights', url: '/manage/holiday', icon: Lightbulb, count: waiting.holiday },`
4. `resources/js/pages/dashboard.tsx`, in `QUEUES` after `art`: `{ key: 'holiday', one: 'Holiday Lights signup', many: 'Holiday Lights signups', href: '/manage/holiday', action: 'Open signups' },`
5. `resources/js/app.tsx`: import `isHolidayTitle` from `./lib/mrv/holiday` and use `title: (title) => (isHolidayTitle(title) ? title : pageTitle(title, siteName, builtInName))`.
6. `resources/js/components/admin/role-picker.tsx`: end the editor help with ", and reviews Holiday Lights signups."; `resources/js/layouts/shell-by-audience.test.ts`: add `'holiday-admin'` to `STAFF_FOLDERS`; `resources/js/components/mrv/navigation.test.ts`: add `'holiday'` to the expected ids.
7. `config/ziggy.php`: add `'holiday.index'`, `'holiday.create'`, `'holiday.store'` after `'outdoors.show'`. `config/inertia.php`: remove the `held/holiday-lights/js/pages` line from the testing paths.
8. `config/services.php`: set `holiday_lights.enabled` to true, and the season's `year`, `signups_close` and `map_id`.
9. The manual: put back the text removed by the commit that held this section out (`git log -- resources/manual/04-community.md`), which has the Holiday Lights page section, the editor section, the connections row and section, and the sources and administrator lines.
10. `npm run build`, run both test suites, and commit `public/build/`.
