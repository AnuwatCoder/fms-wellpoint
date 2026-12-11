# UI/UX Design Specification

## Design language

- Mobile-first health application: calm, friendly, credible and uncluttered.
- Rounded 16–24 px cards, restrained soft shadows and clear content hierarchy.
- Primary `#0D9488`, secondary `#14B8A6`, accent `#F59E0B`, success `#22C55E`, danger `#EF4444`, canvas `#F8FAFC`, text `#0F172A`.
- Typography: Noto Sans Thai, Inter and system fallbacks; body text at least 16 px for primary content.
- Lucide icons are vendored as local Flux components so rendering does not depend on a third-party CDN.
- Light and dark color tokens maintain semantic contrast.

## Navigation

Desktop uses a sticky sidebar, account menu and grouped navigation. Mobile uses a fixed five-item bottom bar: Home, Walking, Activities, Ranking and Profile. Items whose modules are not built are visually disabled and inaccessible, not routed to fake pages.

## Phase 2 member home specification

1. Greeting and privacy-safe status.
2. Daily circular step progress with textual value and goal.
3. Today/available/lifetime WellPoint cards.
4. Start Walking and Upload Evidence primary actions.
5. Seven-day chart with accessible table/summary alternative.
6. Active challenge, earned badges and recent verified activity.

## Interaction and accessibility

- Interactive targets are at least 44×44 CSS pixels on touch layouts.
- Every form control has a visible label, server error and focus state.
- Do not rely on color alone for approval, risk or online states.
- Respect `prefers-reduced-motion`; motion is decorative and short.
- Charts require text summaries and keyboard-accessible filters.
- Thai copy uses direct, non-technical language; risky or estimated data is explicitly labelled.
- User-provided names/descriptions are escaped; uploaded evidence is never embedded from a public path.

## Browser/device constraints

| Capability | Android Chrome / installed PWA | iPhone Safari / Home Screen web app | Desktop Chrome/Edge |
|---|---|---|---|
| Install | Browser install prompt when criteria are met | Add to Home Screen; current iOS can open Home Screen sites as web apps | Install supported when criteria are met |
| DeviceMotion | HTTPS, hardware and permission dependent; foreground only for reliable counting | HTTPS; permission must follow a user gesture; foreground only for reliable counting | Usually no usable motion hardware |
| Background Sync | Use only after feature detection | Do not depend on it; provide foreground sync fallback | Feature-detect |
| Web Push | Supported after explicit permission | Supported for Home Screen web apps; permission must follow direct interaction | Supported after permission |
| Health stores | No direct Health Connect access from a PWA | No direct HealthKit access from a PWA | Not applicable |

The implementation must pause/mark a walking session when the document becomes hidden because a background tab, minimized window or screen-off state is hidden to the page. Background Sync is limited availability and HTTPS-only. References: [MDN DeviceMotion permission](https://developer.mozilla.org/en-US/docs/Web/API/DeviceMotionEvent/requestPermission_static), [MDN Background Sync](https://developer.mozilla.org/en-US/docs/Web/API/Background_Synchronization_API), [MDN Page Visibility](https://developer.mozilla.org/en-US/docs/Web/API/Page_Visibility_API), and [WebKit Web Push on iOS/iPadOS](https://webkit.org/blog/13878/web-push-for-web-apps-on-ios-and-ipados/).
