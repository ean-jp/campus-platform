# Marketplace photo checklist

Save each photo in `public/assets/images/items/` named after the item id (`1.jpg`, `2.png`, `3.webp`...). Then run, from the project root:

    python3 database/tools/use_item_photos.py

and (if your database is already imported) run `database/migrations/2026_12_05_seed_item_images.sql` once in phpMyAdmin.
Items without a photo keep their illustration.

**Tips**
- Free sources: Unsplash, Pexels, Pixabay (check each licence; credit the photographer if required). Ghanaian dishes are easier to find with a Google Images search, but only use pictures you have the right to use.
- JPG, PNG or WebP only, under 2 MB each (about 1200 px wide is plenty).
- Landscape or square, with the item centred: cards crop to a 4:3 box.
- Items 101-104 only exist if you imported `seed_p4_vendor_demo.sql`.

| Done | File name | Item | Search for |
|---|---|---|---|
| [ ] | `1.jpg` | Jollof Rice with Chicken | jollof rice grilled chicken |
| [ ] | `2.jpg` | Waakye Special | waakye rice beans egg |
| [ ] | `3.jpg` | Banku and Tilapia | banku grilled tilapia |
| [ ] | `4.jpg` | Fried Rice and Beef | fried rice beef plate |
| [ ] | `5.jpg` | Red Red with Plantain | red red beans stew fried plantain |
| [ ] | `6.jpg` | Kenkey and Fried Fish | ga kenkey fried fish |
| [ ] | `7.jpg` | Plain Rice and Stew | white rice tomato stew |
| [ ] | `8.jpg` | Vegetable Salad Bowl | salad bowl boiled egg |
| [ ] | `9.jpg` | Meat Pie | meat pie pastry |
| [ ] | `10.jpg` | Chicken Samosa (3 pcs) | chicken samosas dipping sauce |
| [ ] | `11.jpg` | Doughnut | sugar doughnut |
| [ ] | `12.jpg` | Bofrot (5 pcs) | puff puff bofrot |
| [ ] | `13.jpg` | Spring Rolls (4 pcs) | vegetable spring rolls |
| [ ] | `14.jpg` | Peanut Packet | roasted groundnuts packet |
| [ ] | `15.jpg` | Plantain Chips | plantain chips bowl |
| [ ] | `16.jpg` | Fruit Cup | pineapple watermelon pawpaw fruit cup |
| [ ] | `17.jpg` | Iced Coffee | iced coffee glass |
| [ ] | `18.jpg` | Mango Smoothie | mango smoothie glass |
| [ ] | `19.jpg` | Sobolo (500ml) | sobolo hibiscus drink bottle |
| [ ] | `20.jpg` | Fresh Orange Juice | fresh orange juice glass |
| [ ] | `21.jpg` | Hot Chocolate | hot chocolate mug |
| [ ] | `22.jpg` | Bottled Water (750ml) | bottled water |
| [ ] | `23.jpg` | A4 Notebook (200 pages) | hardcover ruled notebook |
| [ ] | `24.jpg` | Ballpoint Pens (pack of 10) | blue ballpoint pens pack |
| [ ] | `25.jpg` | Highlighter Set (5 colours) | highlighter pens set |
| [ ] | `26.jpg` | Scientific Calculator | scientific calculator |
| [ ] | `27.jpg` | Sticky Notes Pack | sticky notes colourful |
| [ ] | `28.jpg` | A4 Printing (per page) | printer printing paper |
| [ ] | `29.jpg` | USB Flash Drive 32GB | usb flash drive |
| [ ] | `30.jpg` | Pencil Case | zip pencil case |
| [ ] | `31.jpg` | Kente Bracelet | kente bracelet |
| [ ] | `32.jpg` | Kente Tote Bag | kente tote bag |
| [ ] | `33.jpg` | Campus Hoodie | fleece hoodie |
| [ ] | `34.jpg` | Beaded Necklace | handmade beaded necklace |
| [ ] | `35.jpg` | Baseball Cap | baseball cap |
| [ ] | `36.jpg` | Kente Bow Tie | kente bow tie |
| [ ] | `37.jpg` | Canvas Backpack | canvas backpack |
| [ ] | `38.jpg` | Phone Charger (USB-C) | usb-c phone charger |
| [ ] | `39.jpg` | Earphones | wired earphones |
| [ ] | `40.jpg` | Power Bank 10000mAh | power bank |
| [ ] | `41.jpg` | Phone Case | silicone phone case |
| [ ] | `42.jpg` | Laptop Stand | aluminium laptop stand |
| [ ] | `43.jpg` | Bluetooth Speaker | portable bluetooth speaker |
| [ ] | `101.jpg` | Wireless Earbuds (demo) | wireless earbuds case |
| [ ] | `102.jpg` | Intro to Economics Textbook (demo) | economics textbook |
| [ ] | `103.jpg` | Chin Chin Pack (demo) | chin chin snack |
| [ ] | `104.jpg` | Desk Lamp (demo) | led desk lamp |
