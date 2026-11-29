-- One-time top-up for databases created before dishes 11-20 existed (they only have the original ten).
-- Safe to re-run: a dish is skipped when its id or name is already present. Nothing is updated or deleted.
-- Usage (macOS/Linux): mysql -u root -p tidebites < database/add-dishes-11-20.sql
SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci;

INSERT INTO food_items (id, name, description, price, category, image_path, image_alt, sort_order)
SELECT seed.id, seed.name, seed.description, seed.price, seed.category, seed.image_path, seed.image_alt, seed.sort_order
FROM (
    SELECT 11 AS id, 'Curry Omurice' AS name, 'Fluffy Japanese-style omelet folded over seasoned fried rice and generously smothered in rich, savory curry sauce. A satisfying classic that hits the spot.' AS description, 149.00 AS price, 'meals' AS category, 'assets/images/curry-omurice.jpg' AS image_path, 'Japanese omelet rice covered in rich curry sauce.' AS image_alt, 11 AS sort_order
    UNION ALL
    SELECT 12, 'Tomato Pasta', 'Al dente spaghetti tossed in a bright, slow-simmered tomato and herb sauce, finished with a sprinkle of grated cheese. Light, tangy, and always comforting.', 139.00, 'meals', 'assets/images/tomato-pasta.jpg', 'Spaghetti in tangy tomato herb sauce topped with grated cheese.', 12
    UNION ALL
    SELECT 13, 'Classic Taiwanese Combo', 'Braised minced pork over steamed rice, paired with a bowl of fresh, delicate fish soup and blanched seasonal greens. An authentic taste of home-style Taiwanese comfort.', 129.00, 'meals', 'assets/images/classic-taiwanese-combo.jpg', 'Taiwanese braised pork rice served with clear fish soup and blanched greens.', 13
    UNION ALL
    SELECT 14, 'Caramel Custard Pudding', 'Silky-smooth baked egg pudding infused with vanilla and crowned with a bittersweet golden caramel glaze. Melt-in-your-mouth sweetness in every spoonful.', 65.00, 'desserts', 'assets/images/caramel-custard-pudding.jpg', 'Silky baked custard pudding topped with golden caramel sauce.', 14
    UNION ALL
    SELECT 15, 'Boba Shaved Ice', 'Finely shaved ice topped with chewy brown sugar tapioca pearls and a drizzle of sweet condensed milk. The ultimate cool-down treat on a warm day.', 85.00, 'desserts', 'assets/images/boba-shaved-ice.jpg', 'Shaved ice dessert topped with brown sugar tapioca pearls and condensed milk.', 15
    UNION ALL
    SELECT 16, 'Fresh Fruit Soufflé', 'Airy, cloud-like Japanese soufflé pancakes layered with lightly sweetened whipped cream and vibrant seasonal fruits. Soft, jiggly, and picture-perfect.', 169.00, 'desserts', 'assets/images/fresh-fruit-souffle.jpg', 'Fluffy Japanese soufflé pancakes topped with whipped cream and fresh seasonal fruit.', 16
    UNION ALL
    SELECT 17, 'Rich Chocolate Cake', 'Moist, decadent dark chocolate sponge layered with velvety chocolate ganache. Deeply cocoa-rich for true chocolate lovers.', 95.00, 'desserts', 'assets/images/rich-chocolate-cake.jpg', 'Slice of dark chocolate layer cake coated in rich chocolate ganache.', 17
    UNION ALL
    SELECT 18, 'Korean Kimchi Tofu Stew', 'Spicy, tangy fermented kimchi simmered with silky soft tofu, sliced pork, and vegetables in a bubbling broth, served with steamed rice. Bold and warming.', 159.00, 'meals', 'assets/images/korean-kimchi-tofu-stew.jpg', 'Bubbling spicy Korean kimchi stew with soft tofu, pork, and a bowl of rice.', 18
    UNION ALL
    SELECT 19, 'Pork Udon Noodle Soup', 'Chewy, thick udon noodles and tender pork slices in a clear, savory dashi broth, topped with crisp green onions and fish cake. Simple, warm, and deeply soothing.', 139.00, 'meals', 'assets/images/pork-udon-noodle-soup.jpg', 'Thick udon noodles and sliced pork in clear broth with green onions and fish cake.', 19
    UNION ALL
    SELECT 20, 'Seafood Pasta', 'Al dente spaghetti loaded with plump shrimp, squid rings, and clams in a savory garlic-white wine tomato sauce. Fresh coastal flavors in every bite.', 189.00, 'meals', 'assets/images/seafood-pasta.jpg', 'Spaghetti tossed with shrimp, squid, and clams in a garlic tomato sauce.', 20
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM food_items f WHERE f.id = seed.id OR f.name = seed.name);

SELECT COUNT(*) AS food_count FROM food_items;
