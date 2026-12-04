<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * Independent expected seed fixture for database regression tests.
 *
 * Extracted from the Phase I static menu baseline (never from SQL, API, or DB):
 *   Source commit:   75cbb4ce30980d46fe683310f953879d528d07df (Phase I main)
 *   Source file:     index.html
 *   Git blob OID:    d288ae3d620f62e522a20c86e29e99e058b90960
 *   Raw SHA-256:     4a9fd02d2952947b9893dc87bd0fe64414480385839c867580b9aa863aac3a1f
 *
 * Dishes 11-20 added 2026-11-28 from the team's approved Phase II menu (add meals),
 * with the duplicate name (id 12 -> Tomato Pasta) and souffle image path corrected.
 * Maintenance note: when official dishes are expanded further,
 * update this fixture from the approved menu content specification independently
 * of database/tidebites.sql so tests verify SQL seed integrity rather than
 * comparing SQL against itself.
 */
$rows = [
    [
        'id' => 1,
        'name' => 'Thai Basil Pork Rice',
        'description' => 'Savory minced pork with fragrant basil and vegetables, served over fluffy rice and topped with two sunny-side-up eggs. A hearty pick for a busy day.',
        'price' => '129.00',
        'category' => 'meals',
        'image_path' => 'assets/images/thai-basil-pork-rice.jpg',
        'image_alt' => 'Thai basil minced pork and vegetables served with rice and two fried eggs.',
        'sort_order' => 1,
    ],
    [
        'id' => 2,
        'name' => 'Chicken Oyakodon Bowl',
        'description' => 'A comforting rice bowl with tender chicken, egg, and sweet onions, finished with a sprinkle of green onions and sesame.',
        'price' => '139.00',
        'category' => 'meals',
        'image_path' => 'assets/images/chicken-oyakodon-bowl.jpg',
        'image_alt' => 'Chicken and egg rice bowl topped with green onions, sesame, and vegetables.',
        'sort_order' => 2,
    ],
    [
        'id' => 3,
        'name' => 'Taiwanese Fish Ball Noodle Soup',
        'description' => 'Springy fish balls, sliced chicken, noodles, and fresh greens in a light, savory broth. A warm bowl of comfort between classes.',
        'price' => '139.00',
        'category' => 'meals',
        'image_path' => 'assets/images/taiwanese-fish-ball-noodle-soup.jpg',
        'image_alt' => 'Taiwanese noodle soup with fish balls, sliced chicken, and green vegetables.',
        'sort_order' => 3,
    ],
    [
        'id' => 4,
        'name' => 'Roasted Chicken Set Meal',
        'description' => 'A golden roasted chicken leg served with steamed rice, vegetables, and tasty sides. Everything you need in one satisfying plate.',
        'price' => '169.00',
        'category' => 'meals',
        'image_path' => 'assets/images/roasted-chicken-set-meal.jpg',
        'image_alt' => 'Roasted chicken leg set with rice, vegetables, and small side dishes.',
        'sort_order' => 4,
    ],
    [
        'id' => 5,
        'name' => 'Tomato Udon Soup',
        'description' => 'Thick udon noodles in a tangy tomato broth with sliced meat, egg, and green onions. Bright, savory, and wonderfully comforting.',
        'price' => '159.00',
        'category' => 'meals',
        'image_path' => 'assets/images/tomato-udon-soup.jpg',
        'image_alt' => 'Tomato broth udon with sliced meat, egg, green onions, and fish cake.',
        'sort_order' => 5,
    ],
    [
        'id' => 6,
        'name' => 'Beef and Egg Noodles',
        'description' => 'Juicy beef slices and a sunny-side-up egg over a bowl of noodles. A filling favorite when you need an energy boost.',
        'price' => '179.00',
        'category' => 'meals',
        'image_path' => 'assets/images/beef-and-egg-noodles.jpg',
        'image_alt' => 'Beef slices and a fried egg served over noodles in a dark bowl.',
        'sort_order' => 6,
    ],
    [
        'id' => 7,
        'name' => 'Chilled Pork Noodle Bowl',
        'description' => 'A colorful bowl of chilled noodles with sliced pork, edamame, cucumber, lotus root, and sweet corn, finished with a savory sauce.',
        'price' => '149.00',
        'category' => 'meals',
        'image_path' => 'assets/images/chilled-pork-noodle-bowl.jpg',
        'image_alt' => 'Chilled noodles topped with pork, edamame, cucumber, lotus root, and corn.',
        'sort_order' => 7,
    ],
    [
        'id' => 8,
        'name' => 'Watermelon Snow Ice',
        'description' => 'Light, fluffy shaved milk ice topped with juicy watermelon cubes. A refreshing little escape on a sunny afternoon.',
        'price' => '99.00',
        'category' => 'desserts',
        'image_path' => 'assets/images/watermelon-snow-ice.jpg',
        'image_alt' => 'White shaved milk ice generously topped with red watermelon cubes.',
        'sort_order' => 8,
    ],
    [
        'id' => 9,
        'name' => 'Mango Snow Ice',
        'description' => 'Delicate ribbons of shaved milk ice piled high with sweet mango pieces and a fruity drizzle. Bright, tropical, and irresistible.',
        'price' => '109.00',
        'category' => 'desserts',
        'image_path' => 'assets/images/mango-snow-ice.jpg',
        'image_alt' => 'A bowl of yellow shaved milk ice topped with fresh mango chunks.',
        'sort_order' => 9,
    ],
    [
        'id' => 10,
        'name' => 'Peanut Tang Yuan',
        'description' => 'Soft and chewy glutinous tang yuan topped with crushed peanut powder and served in a sweet sauce. A cozy Taiwanese dessert.',
        'price' => '79.00',
        'category' => 'desserts',
        'image_path' => 'assets/images/peanut-rice-dumplings.jpg',
        'image_alt' => 'White glutinous tang yuan coated with peanut powder in a dark sweet sauce.',
        'sort_order' => 10,
    ],
    [
        'id' => 11,
        'name' => 'Curry Omurice',
        'description' => 'Fluffy Japanese-style omelet folded over seasoned fried rice and generously smothered in rich, savory curry sauce. A satisfying classic that hits the spot.',
        'price' => '149.00',
        'category' => 'meals',
        'image_path' => 'assets/images/curry-omurice.jpg',
        'image_alt' => 'Japanese omelet rice covered in rich curry sauce.',
        'sort_order' => 11,
    ],
    [
        'id' => 12,
        'name' => 'Tomato Pasta',
        'description' => 'Al dente spaghetti tossed in a bright, slow-simmered tomato and herb sauce, finished with a sprinkle of grated cheese. Light, tangy, and always comforting.',
        'price' => '139.00',
        'category' => 'meals',
        'image_path' => 'assets/images/tomato-pasta.jpg',
        'image_alt' => 'Spaghetti in tangy tomato herb sauce topped with grated cheese.',
        'sort_order' => 12,
    ],
    [
        'id' => 13,
        'name' => 'Classic Taiwanese Combo',
        'description' => 'Braised minced pork over steamed rice, paired with a bowl of fresh, delicate fish soup and blanched seasonal greens. An authentic taste of home-style Taiwanese comfort.',
        'price' => '129.00',
        'category' => 'meals',
        'image_path' => 'assets/images/classic-taiwanese-combo.jpg',
        'image_alt' => 'Taiwanese braised pork rice served with clear fish soup and blanched greens.',
        'sort_order' => 13,
    ],
    [
        'id' => 14,
        'name' => 'Caramel Custard Pudding',
        'description' => 'Silky-smooth baked egg pudding infused with vanilla and crowned with a bittersweet golden caramel glaze. Melt-in-your-mouth sweetness in every spoonful.',
        'price' => '65.00',
        'category' => 'desserts',
        'image_path' => 'assets/images/caramel-custard-pudding.jpg',
        'image_alt' => 'Silky baked custard pudding topped with golden caramel sauce.',
        'sort_order' => 14,
    ],
    [
        'id' => 15,
        'name' => 'Boba Shaved Ice',
        'description' => 'Finely shaved ice topped with chewy brown sugar tapioca pearls and a drizzle of sweet condensed milk. The ultimate cool-down treat on a warm day.',
        'price' => '85.00',
        'category' => 'desserts',
        'image_path' => 'assets/images/boba-shaved-ice.jpg',
        'image_alt' => 'Shaved ice dessert topped with brown sugar tapioca pearls and condensed milk.',
        'sort_order' => 15,
    ],
    [
        'id' => 16,
        'name' => 'Fresh Fruit Soufflé',
        'description' => 'Airy, cloud-like Japanese soufflé pancakes layered with lightly sweetened whipped cream and vibrant seasonal fruits. Soft, jiggly, and picture-perfect.',
        'price' => '169.00',
        'category' => 'desserts',
        'image_path' => 'assets/images/fresh-fruit-souffle.jpg',
        'image_alt' => 'Fluffy Japanese soufflé pancakes topped with whipped cream and fresh seasonal fruit.',
        'sort_order' => 16,
    ],
    [
        'id' => 17,
        'name' => 'Rich Chocolate Cake',
        'description' => 'Moist, decadent dark chocolate sponge layered with velvety chocolate ganache. Deeply cocoa-rich for true chocolate lovers.',
        'price' => '95.00',
        'category' => 'desserts',
        'image_path' => 'assets/images/rich-chocolate-cake.jpg',
        'image_alt' => 'Slice of dark chocolate layer cake coated in rich chocolate ganache.',
        'sort_order' => 17,
    ],
    [
        'id' => 18,
        'name' => 'Korean Kimchi Tofu Stew',
        'description' => 'Spicy, tangy fermented kimchi simmered with silky soft tofu, sliced pork, and vegetables in a bubbling broth, served with steamed rice. Bold and warming.',
        'price' => '159.00',
        'category' => 'meals',
        'image_path' => 'assets/images/korean-kimchi-tofu-stew.jpg',
        'image_alt' => 'Bubbling spicy Korean kimchi stew with soft tofu, pork, and a bowl of rice.',
        'sort_order' => 18,
    ],
    [
        'id' => 19,
        'name' => 'Pork Udon Noodle Soup',
        'description' => 'Chewy, thick udon noodles and tender pork slices in a clear, savory dashi broth, topped with crisp green onions and fish cake. Simple, warm, and deeply soothing.',
        'price' => '139.00',
        'category' => 'meals',
        'image_path' => 'assets/images/pork-udon-noodle-soup.jpg',
        'image_alt' => 'Thick udon noodles and sliced pork in clear broth with green onions and fish cake.',
        'sort_order' => 19,
    ],
    [
        'id' => 20,
        'name' => 'Seafood Pasta',
        'description' => 'Al dente spaghetti loaded with plump shrimp, squid rings, and clams in a savory garlic-white wine tomato sauce. Fresh coastal flavors in every bite.',
        'price' => '189.00',
        'category' => 'meals',
        'image_path' => 'assets/images/seafood-pasta.jpg',
        'image_alt' => 'Spaghetti tossed with shrimp, squid, and clams in a garlic tomato sauce.',
        'sort_order' => 20,
    ],
];

// B-1 approved seed expectation, independent of SQL extraction.
$rows[]=['id'=>21,'name'=>'Black Tea','description'=>'A refreshing black tea to enjoy with your meal.','price'=>'25.00','category'=>'drinks','image_path'=>'assets/images/black-tea.png','image_alt'=>'A cup of black tea.','sort_order'=>0];
$rows[]=['id'=>22,'name'=>'Fresh Milk Tea','description'=>'Smooth black tea with fresh milk for a comforting sip.','price'=>'45.00','category'=>'drinks','image_path'=>'assets/images/fresh-milk-tea.png','image_alt'=>'A cup of fresh milk tea.','sort_order'=>0];
usort($rows,static fn($a,$b)=>[$a['sort_order'],$a['id']]<=>[$b['sort_order'],$b['id']]);
return $rows;
