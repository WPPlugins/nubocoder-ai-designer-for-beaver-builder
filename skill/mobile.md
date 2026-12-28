# Chapter: phone layout for a desktop-only design

When the design has no phone CSS (the digest shows no `@sm{…}`), ask in the intake (never force it): "the design has no phone styles: should I adapt it, or use Beaver Builder's defaults (columns stack, sizes stay)?" Explain the difference in one line. Default: "I adapt it".

Rules (style@sm, ≤768px), applied the same way everywhere:
- **Columns and grids stack**: box grids `columns: 1` (or 2 for small cards/logos/photos); flex rows of cards `direction: column`; stacked items get a bottom margin = the desktop gap (min 16).
- **Type**: h1 × 0.65 (min 32px), h2 × 0.72 (min 26px), h3 × 0.85 (min 20px); body text keeps its size if ≤ 18px, else 17px; line-heights stay.
- **Spacing**: row top/bottom padding × 0.6 (min 40px), side padding 20px; card padding × 0.75 (min 20px); gaps × 0.6 (min 12px).
- **Images** full width; side-by-side image + text → image first (move it first with the `order` style key in `style@sm` only if the design's reading order needs it).
- **Display numbers** (prices, stat figures, big quotes): like h2 (× 0.72, min 28px); quotes × 0.85.
- **Footer**: link columns 2 per row, the brand block full width above them.
- **Rows with their own padding**: each needs its `style@sm` padding (side 20px), the site default doesn't reach them.
- **Buttons** keep their size; a row of buttons wraps (`wrap: wrap`, gap 12).
- **Nav**: with a WordPress menu, BB's Menu module gives the mobile toggle; without one, hide the links at phone width (`show: desktop`) and say so.
- Hide nothing else.

Report that the phone layout is an adaptation, not the designer's, so the user reviews it (AJUSTES mode, when available, for their changes).
