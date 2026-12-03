# Working philosophy

This project is a demo of one back-office screen (the BDE list, its details form and an
import) built with Symfony UX Live Components. Live Components is Symfony's counterpart of
Laravel Livewire: the state of a piece of the page lives in a PHP class, the server
re-renders its template on every interaction, and the page updates in place.

The point of the demo is less the screen than the way it is put together. This document
describes that way of working.

## 1. Every screen is reached the same way

```
route -> controller -> page template -> live component -> partials
```

- The **controller** only renders a page template. It has no logic.
- The **page template** is an ordinary Twig template. It extends the layout (which holds the
  main menu), places the buttons and the title, and mounts the live component with one tag.
- The **live component** is where the screen's behaviour lives.
- The **partials** are pieces of the live component's template, cut out for readability.

Because every screen follows the same five steps, finding where something happens never
requires a search.

## 2. One live component owns a screen

Each screen has exactly one live component, named after what the screen is:
`BdeListLiveComponent`, `BdeDetailsLiveComponent`, `BdeImportLiveComponent`.

That class holds everything the screen does: its state, its database query and its
actions. There are no repositories, services, managers, DTOs or form types behind it, and
no JavaScript written by hand. To understand a screen, open its class and its template.

A helper is extracted only when the same code is needed several times in that class (for
example the "column contains any of these values" condition used by six filters). A helper
used once is written inline.

Two live components on one page stay independent. When one needs the other to react, it
emits an event and the other listens (the import tells the list to refresh this way).

## 3. Names say what a thing is

- Only live components end in `LiveComponent`. Anything without that ending only displays.
- A live component is named after the screen, not after one part of it: `List`, not `Table`,
  because the list is the filters, the active-filter cards, the table and the pagination.
- No abbreviations: `navisionCode`, not `navCode`.
- Page templates are named after the screen too: `list_page`, `details_page`.

## 4. Folders

The Symfony default layout, with two additions: a `Live` folder for live component
classes, and a `live` / `partials` split for their templates.

```
src/
    Controller/BdeController.php
    Entity/SaleForce.php
    Command/SeedBdeCommand.php
    Live/Bde/                          one folder per feature
        BdeListLiveComponent.php
        BdeDetailsLiveComponent.php
        BdeImportLiveComponent.php
templates/
    base.html.twig                     layout with the main menu
    bde/                               page templates
        list_page.html.twig
        details_page.html.twig
    components/bde/
        live/                          one template per live component
            BdeListLiveComponent.html.twig
            BdeDetailsLiveComponent.html.twig
            BdeImportLiveComponent.html.twig
        partials/                      the pieces that only display
            BdeTableFilterComponent.html.twig
            BdeTableComponent.html.twig
            BdeTableRowComponent.html.twig
            BdeTablePaginationComponent.html.twig
```

Template folder names are lowercase. The folders under `src/` keep their capitals because
PHP folder names must match the namespace.

## 5. Partials are plain includes

A partial is not a reusable component. It belongs to one live component and exists so that
its template is not one long file. So it is pulled in with `include`, and it sees every
variable of the template that includes it: the live component itself (`this`) and its
properties. Nothing is passed down by hand.

Two rules keep that from becoming guesswork:

- Each partial starts with a comment listing what it reads.
- A value that only exists at the place of the include, such as the current row of a loop,
  is passed explicitly: `include('...BdeTableRowComponent.html.twig', {bde: bde})`.

A partial holds no state. Its inputs and buttons drive the live component whose template
it is part of.

## 6. Explicit over magic

Where the framework offers a shorthand that hides what happens, the long form is preferred.

- A live component names its template on its own attribute:
  `#[AsLiveComponent(template: 'components/bde/live/BdeListLiveComponent.html.twig')]`.
- A form names the event that triggers its action:
  `data-action="submit->live#action:prevent"`, not `data-action="live#action:prevent"`.

This is applied on the details form. The filter form and the buttons that use the
`live_action()` helper still use the short form.

## 7. State is opt-in and treated as user input

- A property is part of a component's state only if it is marked `#[LiveProp]`.
- It gets `writable: true` only if the browser itself must change it (a form field). Anything
  else is changed by an action on the server.
- It gets `url: true` when a reload or a shared link should keep it (filters, page number,
  rows per page).
- A method can be called from the browser only if it is marked `#[LiveAction]`.
- Everything writable or kept in the URL is whatever the user sent. It is checked before
  use: the page number is kept within range, rows per page must be one of the offered
  choices, and a filter name sent by a button must be a known filter.

## 8. Simple to read

Plain PHP and Twig, descriptive names, short methods. Columns and form fields are written
out one by one rather than generated from a configuration array. A short comment explains
a Live Components concept at the place where it first appears.
