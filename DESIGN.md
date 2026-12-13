---
name: LUNET
description: A gallery of eyewear objects in Luxe Noir and Soft Oat.
colors:
  luxe-noir: "#171715"
  soft-oat: "#f3efe6"
  paper: "#fcfbf8"
  stone: "#e9e3d7"
  serif-accent: "#8a7d69"
  campaign-white: "#fff"
  studio: "#e9e4da"
  soft: "#faf8f2"
  muted: "#6d675d"
  line: "#d9d2c5"
  warm-focus: "#76634d"
  campaign: "#e8e1d5"
  footer: "#e4ded2"
  error: "#a33232"
typography:
  display:
    fontFamily: "Bodoni Moda, Georgia, serif"
    fontSize: "clamp(52px,7.4vw,96px)"
    fontWeight: 400
    lineHeight: 0.95
    letterSpacing: "-0.015em"
  headline:
    fontFamily: "Bodoni Moda, Georgia, serif"
    fontSize: "clamp(36px,4.8vw,72px)"
    fontWeight: 400
    lineHeight: 1
    letterSpacing: "-0.015em"
  title:
    fontFamily: "Geist, sans-serif"
    fontSize: "24px"
    fontWeight: 500
    lineHeight: 1.08
    letterSpacing: "-0.035em"
  body:
    fontFamily: "Geist, sans-serif"
    fontSize: "15px"
    lineHeight: 1.55
  label-caps:
    fontFamily: "Geist, sans-serif"
    fontSize: "11px"
    fontWeight: 500
    lineHeight: 1.4
    letterSpacing: "0.16em"
  wordmark:
    fontFamily: "Bodoni Moda, Georgia, serif"
    fontSize: "28px"
    fontWeight: 500
    letterSpacing: "0.32em"
  label:
    fontFamily: "Geist, sans-serif"
    fontSize: "13px"
    fontWeight: 500
    lineHeight: 1.3
rounded:
  field: "8px"
  photo: "0px"
  panel: "18px"
  campaign: "22px"
  pill: "50px"
spacing:
  compact: "8px"
  small: "12px"
  medium: "20px"
  mobile-gutter: "22px"
  panel: "32px"
  mobile-section: "48px"
  section: "80px"
components:
  button-primary:
    backgroundColor: "{colors.luxe-noir}"
    textColor: "#fff"
    rounded: "{rounded.pill}"
    padding: "14px 25px"
    typography: "{typography.label}"
  button-outline:
    backgroundColor: "transparent"
    textColor: "{colors.luxe-noir}"
    rounded: "{rounded.pill}"
    padding: "14px 25px"
  button-outline-hover:
    backgroundColor: "{colors.studio}"
  field:
    backgroundColor: "{colors.soft}"
    textColor: "{colors.luxe-noir}"
    rounded: "{rounded.field}"
    padding: "12px 14px"
  audience-selected:
    backgroundColor: "{colors.luxe-noir}"
    textColor: "{colors.soft-oat}"
    padding: "11px 22px"
  photo-card:
    backgroundColor: "#ebe7de"
    rounded: "{rounded.photo}"
  enquiry-panel:
    backgroundColor: "{colors.soft}"
    rounded: "{rounded.panel}"
    padding: "32px"
---

# Design System: LUNET

## Overview
**2026-12-10 redesign: "A gallery of objects."** The user chose a mix of Gentle Monster, Ace & Tate and Mr Porter. Every frame is a cut-out studio packshot (scripts/packshots.py) on the Soft Oat field, captioned like a museum label: designer name in Bodoni Moda, model and reference below, a wide-tracked 11px capital label. The home opens on a full-bleed two-photo campaign under a transparent header with a centred, letter-spaced Bodoni wordmark. Editorial campaign tiles break the product wall (2×2). Imagery has square corners; controls keep their pills. Motion: one opening sequence (photos rise through a clip, headline masks, links fade in); everything else is .35s opacity/transform. Bodoni Moda replaces Geist for display, headlines, brand names and the wordmark; Geist stays the interface face. Styles live in public/gallery.css, loaded last. Sections below describe the earlier lookbook where gallery.css does not override them.

### Earlier lookbook notes

**Creative North Star: "Contemporary eyewear lookbook"**

LUNET presents eyewear as a considered wardrobe choice. Large photography, a quiet wordmark and a warm neutral canvas carry the identity. The user-selected THOBY3 quality reference means a clean, carefully finished retail experience with self-hosted Geist and calm product presentation.

The build combines spacious campaign panels with denser collection controls. Native language navigation and Arabic RTL belong to the same visual system. Photography supplies the product evidence; the studio uses clearly identified demonstration frames.

**Key Characteristics:**
- Warm tonal surfaces and Luxe Noir actions.
- Tight, medium-weight headings and readable secondary information.
- Rounded photographs, pill controls and hairline separators.
- Visible audience choices and comfortable mobile controls.

## Colors

The palette moves between warm oat fields and near-black text, with brown secondary tones.

### Primary
- **Luxe Noir:** wordmark, headings, selected audience choices, primary actions and the dark studio feature.

### Neutral
- **Soft Oat:** page and header canvas; reversed text on selected audience choices.
- **Studio:** neutral grouping and hover fields.
- **Soft:** enquiry fields, enquiry panel and floating language options.
- **Muted:** descriptions, references and supporting labels.
- **Line:** hairline divisions and control borders.
- **Warm Focus:** keyboard outlines and field caret; the source variable retains the legacy name `--olive` but its final value is brown.
- **Campaign:** paired editorial and portrait fields.
- **Footer:** the deeper oat footer plane.
- **Error:** invalid fields and validation messages.

### Named Rules
**The Warm Canvas Rule.** Keep the principal canvas and supporting surfaces within the shipped oat family, with Luxe Noir carrying the action hierarchy.

## Typography

**Display Font:** Geist, with sans-serif fallback.
**Body Font:** Geist, with sans-serif fallback.

**Character:** One variable family keeps the interface direct and restrained. Tight tracking and compact leading distinguish headings; supporting copy uses normal spacing and more generous leading. Brand-strip lettering has individual treatments, including Georgia for selected brand names; these are not a second house display face.

### Hierarchy
- **Display:** the frontmatter desktop clamp; mobile campaign headings use `clamp(46px,12.4vw,72px)`. The second masked campaign line uses a warm brown tone.
- **Headline:** section headings follow the frontmatter ramp; mobile section headings use (32px). Collection headings use a separate desktop clamp (36–58px), then (34px) on mobile.
- **Title:** component titles start from the frontmatter role; product names use their own larger ramp and (37px) on mobile.
- **Body:** frontmatter base; descriptive copy commonly uses (13–15px). Paragraphs have a default maximum (70ch), with shorter measures in editorial and product copy.
- **Label:** primary button role; product captions and supporting collection information use (12px), with mobile card action text still (11px). Form labels use (13px); mobile fields use (16px).
- **Wordmark:** medium variable weight (580); desktop (35px), mobile (31px), negative tracking.

### Named Rules
**The One Family Rule.** Use Geist for house interface and editorial typography; preserve individual brand lettering as a brand-specific exception.

## Layout

Containers cap at (1440px), with fluid gutters `clamp(20px,4.4vw,72px)` and (22px) gutters at widths up to (760px). Sections use (80px) vertical padding, reducing to (48px) on mobile. The large-screen campaign caps at (1536px).

Desktop campaign and editorial panels pair copy and photography. Home products use four columns; the collection uses a (200px) filter rail and three product columns. At (1100px), collection products drop to two columns with a narrower filter rail. At (760px), panels stack, home and collection products stay in two columns, product details follow the gallery, and the enquiry layout stacks. Product-grid gaps reduce from (20px) horizontally to (12px).

The header remains sticky: (88px) on desktop and (76px) on mobile. Mobile collection search sits above the filter and sort row in a sticky toolbar below the header. Audience tabs scroll horizontally. Mobile filters occupy the viewport with a sticky heading and bottom action; Arabic opens them from the right. Footer navigation becomes two columns, with the final group spanning both.

## Elevation & Depth

Most content stays flat. Oat tonal fields, rounded clipping and fine rules distinguish regions; product cards have no exterior shadow. Shadows identify floating language menus, dialogs, toast messages and the sticky collection toolbar.

### Shadow Vocabulary
- **Floating surface:** `0 18px 55px #2923181c` for the language menu, mobile navigation and toast.
- **Studio dialog:** `0 24px 100px #17171544`; its backdrop uses dark translucency and (5px) blur.
- **Mobile toolbar:** `0 5px 12px -9px #17171540`.

### Named Rules
**The Flat Product Rule.** Keep product presentation flat; reserve floating depth for overlays and sticky controls.

## Shapes

Pill actions contrast with softly rounded rectangular photographs. Product photo wrappers use the photo radius, including on mobile because the later atelier rule overrides the earlier mobile radius. Campaign panels reduce from (22px) to (16px) on mobile. Enquiry panels use (18px); fields and gallery thumbnails use (8px). Desktop studio dialogs use (20px), then become square fullscreen surfaces on mobile. Circular save controls retain at least (44px) width and height.

## Components

### Buttons
Quiet, compact pills with clear action hierarchy. Primary buttons use Luxe Noir with white text; outline actions use a hairline inset border. Standard actions have a minimum height (50px) and gap (24px). Active controls scale to (.97); keyboard focus uses a (2px) Warm Focus outline with (5px) offset. Outline hover uses Studio; primary hover shifts to warm charcoal (#36332e). Fine-pointer arrow icons move (3px) on hover.

### Chips
Audience choices use a (40px) radius and outlined idle state; selected choices invert to Luxe Noir and Soft Oat. Desktop height starts at (46px), mobile at (44px). Removable filter chips use a (30px) radius, a Line border and minimum height (40px). Checked filter rows gain medium-bold text; disabled rows lower opacity. Mobile checkbox rows reach (46px), with (18px) controls. The sticky Show frames action retains its label and displays an immediately updated result count beside it.

### Cards / Containers
Product cards are unboxed captions below cropped photography. The image aspect ratio is (1/1.05), changing to (1/1.1) on mobile. Product imagery appears at rest; alternate imagery crossfades on fine-pointer hover, with a reveal link inside the image. Save actions float at the upper corner. Gallery images use a larger dedicated field; active thumbnails use full opacity and a thin outline. Enquiry panels use Soft, the panel radius and panel padding, reducing to (25px 20px) on mobile.

### Inputs / Fields
Soft-filled fields have (1px) warm borders, the field radius and frontmatter padding. Labels sit (8px) above. Textareas start at (110px) height. Mobile inputs use (16px) type and a (48px) minimum height. Invalid fields use Error borders and adjacent text; validation summaries use a pale red field. Collection search uses an open field with a hairline base rather than a boxed form field.

### Navigation
The wordmark anchors a three-part desktop header with centered navigation and trailing utilities. Current navigation links underline; desktop hover uses Warm Focus. On mobile the main navigation becomes a full-height drawer with separated link rows. Native locale links use flag imagery, text and a selected check; Arabic sets document direction to RTL while keeping the footer wordmark LTR. Footer groups use plain headings, hairline separation and mobile links with (44px) minimum height.

### Studio and Motion
The studio feature is an inverse Noir panel. Its dialog pairs a camera stage with outlined demo-model choices; selected choices use a darker border and oat fill. Mobile stacks the stage and choices in a fullscreen dialog. Do not imply that the three demonstration models represent exact imported products.

The opening headline rises through masks over (950ms) and the portrait settles over (1200ms). Routine interactions use short fades, slight shifts and the source `--ease-out`; filters slide with `--ease-drawer`. Reduced-motion rules disable animation and transitions and reveal the complete headline and portrait immediately.

## Do's and Don'ts

### Do:
- **Do** use warm tonal fields and Noir actions to establish hierarchy.
- **Do** preserve visible Women, Men and Unisex choices and immediate filter feedback.
- **Do** keep keyboard focus visible, mobile field text readable and controls comfortable to touch.
- **Do** preserve native locale navigation, Arabic RTL and reduced-motion behavior.
- **Do** use real product imagery and clearly distinguish studio demonstrations.

### Don't:
- **Don't** introduce olive as a brand accent; the user's pinned palette is Luxe Noir and Soft Oat.
- **Don't** replace Geist with a system display face or promote individual brand lettering into house typography.
- **Don't** add invented reviews, service promises, verified prices or exact-product studio claims.
- **Don't** turn inherited small print or decorative eyebrow labels into reusable design rules.

Not canonized: isolated sub-12px announcement/studio labels are legibility debt, not a reusable type standard. This documentation pass does not repair application code.
