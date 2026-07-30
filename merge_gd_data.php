<?php
/**
 * GooseDock — Merge real production data (June 8, 2026)
 * Uses INSERT IGNORE — safe, never overwrites existing records.
 * DELETE THIS FILE after running.
 */
require_once __DIR__ . '/config/auth.php';

$db = getDB();
echo "<pre style='font:13px monospace;padding:20px;background:#111;color:#0f0;max-width:900px'>";
echo "GooseDock DATA MERGE — Starting...\n";
echo "Source: u571561899_gd.sql (June 8, 2026)\n";
echo "Mode: INSERT IGNORE — existing records are kept, missing ones added\n\n";

$db->exec("SET FOREIGN_KEY_CHECKS=0");
$db->exec("SET NAMES utf8mb4");

$steps = [];

$steps[] = ['table' => 'users', 'sql' => 'INSERT IGNORE INTO `users` (`id`, `public_id`, `name`, `email`, `password_hash`, `phone`, `role`, `plan_type`, `verified`, `status`, `failed_attempts`, `lock_until`, `created_at`, `updated_at`, `tender_credits`, `bid_credits`, `terms_accepted`, `terms_accepted_at`, `terms_accepted_ip`, `terms_version`, `digital_signature`, `signed_at`, `user_agent`) VALUES
(1, \'PBWHHPHTDZRC6GIZ\', \'GooseDock Admin\', \'admin@goosedock.com\', \'$2b$12$yC1T9aSfp1gQttoLeTbQ3u6EeYin4DOCJ9FW6clrpAejFyqcHkck6\', \'9000000001\', \'admin\', \'premium\', 1, \'active\', 0, NULL, \'2026-04-16 04:09:26\', \'2026-05-19 12:12:07\', 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL),
(5, \'MXMCALVTYY412C31\', \'Shiv\', \'solvetaa@gmail.com\', \'$2y$12$RBKl6GtogreCdiMssPMSaORdmEJiaIidy/frbcAc0hg5TaagZdud.\', \'7828711430\', \'client\', \'normal\', 1, \'active\', 0, NULL, \'2026-05-06 12:51:16\', \'2026-05-18 16:16:13\', 0, 0, 1, \'2026-05-06 12:51:16\', \'106.222.217.157\', \'1.0\', \'Shiv\', \'2026-05-06 12:51:16\', \'Mozilla/5.0 (Windows NT 10.0'];
$steps[] = ['table' => 'agencies', 'sql' => 'INSERT IGNORE INTO `agencies` (`id`, `user_id`, `agency_name`, `tagline`, `bio`, `founded_year`, `employee_count`, `license_no`, `psara_license_number`, `psara_state`, `psara_expiry`, `psara_doc_path`, `experience_years`, `iso_certified`, `iso_type`, `iso_cert_path`, `gst_no`, `services_offered`, `city`, `state`, `pincode`, `coverage_areas`, `states_served`, `specializations`, `achievements`, `website`, `contact_email`, `contact_phone`, `whatsapp`, `logo_path`, `cover_path`, `insurance_info`, `certifications`, `profile_completed`, `profile_updated_at`, `rating`, `doc_path`, `created_at`, `rating_count`, `states_served_list`, `has_training_center`, `has_govt_experience`, `turnover_bucket`, `manpower_bucket`, `has_msme_certificate`) VALUES
(1, 6, \'Shiv\', NULL, NULL, NULL, NULL, \'N-566\', \'N-566\', NULL, \'2026-05-22\', \'agency/66ed45b9dacd3ba5c77c9a4848377e40.jpeg\', 1, 0, NULL, NULL, \'\', \'Unarmed Guards, Armed Guards, Bank Security, Industrial Security\', \'Indore\', \'Madhya Pradesh\', \'452020\', \'\', NULL, NULL, NULL, \'\', \'\', \'7828711430\', \'7828711430\', NULL, NULL, NULL, NULL, 0, \'2026-05-10 08:59:14\', 3.00, NULL, \'2026-05-06 13:10:34\', 0, \'Andhra Pradesh, Arunachal Pradesh, Assam, Bihar, Chhattisgarh, Goa, Gujarat, Jharkhand, Karnataka, Kerala, Madhya Pradesh, Maharashtra, Meghalaya, Mizoram, Nagaland, Odisha, Punjab, Rajasthan, Tamil Nadu, Uttarakhand, West Bengal, Andaman and Nicobar Islands, Chandigarh, Dadra and Nagar Haveli and Daman and Diu, Delhi, Jammu and Kashmir, Ladakh, Lakshadweep\', 0, 0, \'500cr+\', \'5000+\', 0),
(4, 17, \'mukesh security\', NULL, NULL, NULL, NULL, \'123\', \'123\', NULL, \'2026-06-05\', \'uploads/agency/17/psara_1779428864.jpg\', 1, 1, NULL, \'uploads/agency/17/iso_1779428864.jpg\', \'123\', \'Unarmed Guards, Armed Guards, Bouncers, Event Security, VIP Protection, Executive Protection, Corporate Security, Retail Security, Bank Security, Industrial Security, Residential Security, CCTV Monitoring, Patrol Services, Facility Management\', \'Indore\', \'Madhya Pradesh\', \'\', \'pan India\', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, \'2026-06-05 13:18:35\', 3.00, NULL, \'2026-05-19 12:43:55\', 0, \'Bihar, Chhattisgarh, Goa, Gujarat, Haryana, Jharkhand, Madhya Pradesh, Punjab, Rajasthan, Uttar Pradesh, Uttarakhand\', 0, 0, \'0-10cr\', \'0-500\', 1),
(6, 20, \'nkiugf\', NULL, NULL, NULL, NULL, \'knjbh\', \'knjbh\', NULL, \'2026-05-29\', NULL, 1, 0, NULL, NULL, \'nbvyc\', \'Bouncer\', \'West Nimar\', \'Madhya Pradesh\', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, NULL, 3.00, NULL, \'2026-05-26 17:08:01\', 0, NULL, 0, 0, NULL, NULL, 0),
(7, 23, \'Satyengel security and allied services pvt ltd\', NULL, NULL, NULL, NULL, \'N-479\', \'N-479\', NULL, \'2029-02-23\', \'agency/fb2579cdceae9eb31a3c982fb1660503.jpg\', 1, 0, NULL, NULL, \'23ABACS0701N2ZM\', \'Bouncer, Armed Guards, Unarmed Guards, Detective, Event Security, HouseKeeping, VIP Protection\', \'Rewa\', \'Madhya Pradesh\', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, NULL, 3.00, NULL, \'2026-05-30 19:33:35\', 0, NULL, 0, 0, NULL, NULL, 0),
(8, 25, \'arun kumar panday security agency\', NULL, NULL, NULL, NULL, \'PSA/L/93/MP/2025/JUN/3/1275\', \'PSA/L/93/MP/2025/JUN/3/1275\', NULL, \'2030-06-25\', \'agency/e3c3843f87d8620fdade28f22fb9117c.pdf\', 1, 1, NULL, NULL, \'07ALBPP2026P1ZX\', \'Unarmed Guards, Armed Guards, Detective Services, Event Security, VIP Protection, Corporate Security, Retail Security, Bank Security, Industrial Security, Residential Security, Patrol Services, Housekeeping, Bouncer, Detective, HouseKeeping\', \'Bhopal\', \'Madhya Pradesh\', \'462038\', \'bhopal,indorerewa,sidhi,chhatarpur,sagar,,vidisha,ujjain,ratlam\', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, \'2026-06-04 16:03:26\', 3.00, NULL, \'2026-06-03 18:54:28\', 0, \'Madhya Pradesh, Delhi\', 1, 1, \'0-10cr\', \'0-500\', 1),
(10, 28, \'xyz security ltd\', NULL, NULL, NULL, NULL, \'mp - 12345\', \'mp - 1234\', NULL, \'2029-06-08\', NULL, 1, 0, NULL, NULL, \'22AAAAAAAA2026\', \'Unarmed Guards, Armed Guards, Event Security, VIP Protection, Retail Security, Housekeeping, Bouncer\', \'Shahjahanpur\', \'Uttar Pradesh\', \'\', \'uttar pradesh\', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, \'2026-06-06 15:47:41\', 3.00, NULL, \'2026-06-06 12:48:45\', 0, \'Bihar, Haryana, Uttar Pradesh, Chandigarh\', 0, 0, \'0-10cr\', \'0-500\', 1)'];
$steps[] = ['table' => 'clients', 'sql' => 'INSERT IGNORE INTO `clients` (`id`, `user_id`, `company_name`, `gst_no`, `aadhar_no`, `pan_no`, `contact_person`, `address`, `doc_path`, `created_at`) VALUES
(2, 5, \'Solvetaa\', \'skjs\', NULL, NULL, \'Shiv\', \'Indore\', \'client/3d0470bc0a5450c951617ade531affb3.jpeg\', \'2026-05-06 12:51:16\'),
(7, 22, \'Usha Hospitality\', \'23AAGFU1031R1Z2\', NULL, NULL, \'Shubham Mishra\', \'Flat number A-10/1 Tulsi Towers Bhopal\', NULL, \'2026-05-30 15:04:50\'),
(8, 24, \'Arham Heights Apartment\', NULL, NULL, NULL, \'Ravindra Singh\', \'Arham Heights pulak City Rau Indore\', NULL, \'2026-06-01 17:15:16\')'];
$steps[] = ['table' => 'vendors', 'sql' => 'INSERT IGNORE INTO `vendors` (`id`, `user_id`, `public_id`, `name`, `category`, `tagline`, `description`, `bio`, `founded_year`, `team_size`, `contact_person`, `email`, `phone`, `whatsapp`, `website`, `logo_path`, `cover_path`, `city`, `state`, `coverage_areas`, `services`, `achievements`, `certifications`, `listing_fee`, `is_featured`, `profile_completed`, `profile_updated_at`, `status`, `created_at`, `updated_at`, `address`, `pincode`, `gst_no`, `experience_years`, `listing_fee_paid`, `listing_fee_paid_at`, `listing_fee_amount`) VALUES
(3, 11, \'D8EI98HICQGQRGZ1\', \'Manan Enterprises\', \'Other\', \'\', \'For buying and selling property in Indore and near by Indore covers residential, commercial, industrial, and agricultural types.\', \'For buying and selling property in Indore and near by Indore covers residential, commercial, industrial, and agricultural types.\', NULL, NULL, \'Anshuman Badone\', \'mananenterprises.ind@gmail.com\', \'+919179555756\', \'+919179555756\', \'\', NULL, NULL, \'Indore\', \'Madhya Pradesh\', NULL, \'Property\', NULL, NULL, 0.00, 0, 1, \'2026-05-13 08:43:51\', \'active\', \'2026-05-13 07:43:57\', \'2026-05-13 15:14:31\', \'21/1 A Gayatri paradise near kanadiya indore\', NULL, NULL, 5, 0, NULL, 3400.00),
(4, 12, \'GNAWD78WIJJ7RGDX\', \'Pickshield Security Services Pvt Ltd\', \'Training Centre\', NULL, NULL, NULL, NULL, NULL, \'Nihal Jain\', \'pickshield@gmail.com\', \'8989028080\', NULL, NULL, \'vendor/78d6987f250c491fadafaea5ee27f33e.jpeg\', NULL, \'Indore\', \'Madhya Pradesh\', NULL, \'Training centre\', NULL, NULL, 0.00, 0, 0, NULL, \'active\', \'2026-05-13 08:34:45\', \'2026-05-13 08:35:02\', \'Indore\', NULL, NULL, 2, 0, NULL, 3400.00),
(5, 13, \'6MV8IMPGP9Z7DU6W\', \'kalpana Cottage Industries\', \'Shoes\', \'\', \'WE ARE PAN INDIA SUPPLIER OF INDUSTRIAL SAFETY PRODUCTS WITH GOOD INTERNATIONAL BRANDS LIKE TORPEDO, SUPER ANCHOR, SAFEHAWK, MAGNUM SURGICALS, ADDON SAFETY\', NULL, NULL, NULL, \'Ashish Saha\', \'saleskalpanacottage@gmail.com\', \'9770573293\', \'\', \'\', \'vendor/0b8f9ef3e2ba8ef6768a2685c7dd451c.jpg\', NULL, \'Indore\', \'Madhya Pradesh\', NULL, \'\', NULL, NULL, 0.00, 0, 0, NULL, \'active\', \'2026-05-13 09:20:46\', \'2026-05-13 09:51:24\', \'111-A Bardaan Mandi Palda Indore Near Hanuman Temple teen Emli\', NULL, \'23DEUPS0601N1Z4\', 12, 0, NULL, 3400.00),
(6, 14, \'N5SIKAV29RKINTOR\', \'The Stratosphere\', \'Digital Marketing\', NULL, NULL, NULL, NULL, NULL, \'Rishabh Pandey\', \'rpandey025@gnail.com\', \'9820644294\', NULL, NULL, NULL, NULL, \'Indore\', \'Madhya Pradesh\', NULL, \'onine marketing\\\\nsocial media\', NULL, NULL, 0.00, 0, 0, NULL, \'active\', \'2026-05-13 11:53:59\', \'2026-05-13 11:54:37\', \'238 Anoop Nagar Indore\', NULL, NULL, 15, 0, NULL, 3400.00),
(7, 15, \'63MT3OC11SNVKZPJ\', \'Solvetaa\', \'Software and Websites, Graphic Designing\', \'\', \'Solvetaa builds your professional website, sets up your business management tools, and creates your mobile app — so you get more customers, manage work easily, and grow without the daily chaos.\', \'Solvetaa builds your professional website, sets up your business management tools, and creates your mobile app — so you get more customers, manage work easily, and grow without the daily chaos.\', NULL, NULL, \'Shiv Tiwari\', \'support@solvetaa.com\', \'7000160613\', \'7828711430\', \'https://solvetaa.com\', \'vendor/4da400183d73f53166f7d57325d4ceb0.jpeg\', NULL, \'Indore\', \'Madhya Pradesh\', NULL, \'Website Designing\\\\r\\\\nGraphic Designing\\\\r\\\\nSoftware Development\\\\r\\\\nApp Development (Android & IOS)\', NULL, NULL, 0.00, 0, 1, \'2026-05-13 18:51:47\', \'active\', \'2026-05-13 18:12:15\', \'2026-05-13 18:51:47\', \'Indore, Madhya Pradesh\', \'452010\', NULL, 5, 0, NULL, 3400.00)'];
$steps[] = ['table' => 'vendor_products', 'sql' => 'INSERT IGNORE INTO `vendor_products` (`id`, `vendor_id`, `item_type`, `name`, `price`, `description`, `image_path`, `display_order`, `created_at`) VALUES
(2, 3, \'product\', \'Plot\', \'70 L\', \'1150 Square feet  corner plot with garden facing east and north facing\', \'uploads/vendor/11/p_1778661799_981.jpg\', 1, \'2026-05-13 08:43:19\'),
(3, 5, \'product\', \'Safehawk AQUIRE\', \'575/-\', \'This Is A Most Running Shoes In Security Pithampur, With isi Mark PU Sole Reliable\', \'uploads/vendor/13/p_1778665476_116.jpg\', 1, \'2026-05-13 09:44:36\'),
(4, 5, \'product\', \'ZEEL RAINWEAR\', \'500 to 1200\', \'ZEEL\\\\" Rainwear Authentic PRODUCTS Available on Order\', \'uploads/vendor/13/p_1778665819_462.jpg\', 2, \'2026-05-13 09:50:19\'),
(5, 5, \'product\', \'Safehawk Sport Flynet Safety Shoes\', \'750/-\', \'Safehawk Sports Flynet Industrial Safety Footwear With Great Comfort and Durability And Looks\', \'uploads/vendor/13/p_1778666051_329.jpg\', 3, \'2026-05-13 09:54:11\'),
(6, 5, \'product\', \'Torpedo Air-06C\', \'2500\', \'Torpedo Is An International Safety Shoes Brand, With India Top 5 Comapny, This is a Vegan Sport Safety Ultra Primium Quality Water Repplant Fabric Base Upper Spacially Used By Comapny, Can Compair it With Addidas, Reboke Brands\', \'uploads/vendor/13/p_1778666219_896.jpg\', 4, \'2026-05-13 09:56:59\'),
(7, 5, \'product\', \'Zain Industrial Gumboot 15inch Full Size isi Mark\', \'485/-\', \'Zain ATLANTIC\\\\" GUMBOOT WITH BEST QUALITY FOR ANY INDUSTRIAL USE, HOUSE KEEPING USE, ETC\', \'uploads/vendor/13/p_1778666452_304.jpg\', 5, \'2026-05-13 10:00:52\'),
(8, 7, \'service\', \'Website Development\', \'Starts from 15000/- only\', \'We create professional, modern, and responsive websites for businesses, brands, shops, and personal portfolios. Our websites are mobile-friendly, fast-loading, and designed to help you grow your business online. We provide custom design, easy navigation, contact forms, WhatsApp integration, SEO-friendly setup, and ongoing support based on your requirements.\', \'uploads/vendor/15/p_1778698493_876.png\', 1, \'2026-05-13 18:54:53\')'];
$steps[] = ['table' => 'blogs', 'sql' => 'INSERT IGNORE INTO `blogs` (`id`, `title`, `slug`, `excerpt`, `content`, `cover_image`, `author_id`, `category`, `tags`, `status`, `published_at`, `view_count`, `created_at`, `updated_at`) VALUES
(1, \'Grow Your Security Business 10X with GOOSEDOCK\', \'grow-your-security-business-10x-with-goosedock-c4a82\', NULL, \'Grow Your Security Business by 10X with GOOSEDOCK\\\\r\\\\n\\\\r\\\\nThe private security industry in India is growing faster than ever. From corporate offices and factories to residential societies, hospitals, malls, and warehouses — the demand for professional security services is continuously increasing. Yet, many security agencies still struggle to find quality clients, transparent opportunities, and large-value contracts.\\\\r\\\\n\\\\r\\\\n\\\\r\\\\n India’s 1st Platform for Private Security Tenders is built specifically for the private security industry. It connects security agencies with verified private tenders and high-value business opportunities across multiple sectors.\\\\r\\\\n\\\\r\\\\nThe platform is designed to simplify the entire tender process so agencies can focus on what they do best — delivering professional security services.\\\\r\\\\n\\\\r\\\\n\\\\r\\\\nThe process is simple:\\\\r\\\\n\\\\r\\\\n 1. Register Your Agency\\\\r\\\\n\\\\r\\\\nSecurity agencies can create their profile, showcase their manpower strength, licenses, operational presence, and company capabilities.\\\\r\\\\n\\\\r\\\\n 2. Access Verified Tenders\\\\r\\\\n\\\\r\\\\nInstead of searching endlessly across generic portals, agencies get access to relevant private security tenders from genuine businesses and organizations.\\\\r\\\\n3. Bid with Confidence\\\\r\\\\n\\\\r\\\\nAgencies can participate in opportunities that match their operational capacity and business goals.\\\\r\\\\n\\\\r\\\\n4. Grow Faster\\\\r\\\\n\\\\r\\\\nWinning quality contracts means better revenue, stronger reputation, and long-term growth.\\\\r\\\\n\\\\r\\\\nWhy Security Agencies Need a Dedicated Platform\\\\r\\\\n\\\\r\\\\nMost tender platforms are not built for the security industry. They fail to understand operational requirements like:\\\\r\\\\n\\\\r\\\\n* Manpower deployment\\\\r\\\\n* Compliance documentation\\\\r\\\\n* Training standards\\\\r\\\\n* State-wise licensing\\\\r\\\\n* ESI & PF requirements\\\\r\\\\n* Shift structures\\\\r\\\\n* Security audits\\\\r\\\\n\\\\r\\\\nGOOSEDOCK brings a structured and industry-focused approach that makes the tendering process smarter and more efficient.\\\\r\\\\n\\\\r\\\\nBenefits of Joining GOOSEDOCK\\\\r\\\\n\\\\r\\\\nVerified Opportunities\\\\r\\\\n\\\\r\\\\nEvery opportunity is designed to help agencies connect with genuine business requirements.\\\\r\\\\n\\\\r\\\\nBetter Business Growth\\\\r\\\\n\\\\r\\\\nMore visibility means more opportunities to scale operations and increase turnover.\\\\r\\\\n\\\\r\\\\n### Industry-Focused Platform\\\\r\\\\n\\\\r\\\\nUnlike generic portals, GOOSEDOCK is exclusively focused on private security tenders.\\\\r\\\\n\\\\r\\\\nProfessional Branding\\\\r\\\\n\\\\r\\\\nAgencies can present themselves professionally to potential clients and stand out in the market.\\\\r\\\\n\\\\r\\\\n### Faster Expansion\\\\r\\\\n\\\\r\\\\nWith access to multiple tender opportunities, agencies can expand operations across cities and states.\\\\r\\\\n\\\\r\\\\nEmpowering India’s Security Industry\\\\r\\\\n\\\\r\\\\nIndia’s security sector employs millions of professionals and plays a critical role in protecting businesses and communities. Yet many capable agencies never get access to premium opportunities because the system is fragmented and outdated.\\\\r\\\\n\\\\r\\\\nGOOSEDOCK aims to bridge that gap by creating a transparent, organized, and growth-driven ecosystem for the private security industry.\\\\r\\\\n\\\\r\\\\nThe Future of Security Tendering\\\\r\\\\n\\\\r\\\\nDigital transformation is changing every industry — and private security is no exception. Agencies that adapt early to technology-driven tender systems will have a major competitive advantage in the coming years.\\\\r\\\\n\\\\r\\\\nGOOSEDOCK is not just a platform. It is a growth engine for modern security businesses.\\\\r\\\\n\\\\r\\\\nJoin the Platform That Powers Security Business Growth\\\\r\\\\n\\\\r\\\\nIf you are a private security agency looking to:\\\\r\\\\n\\\\r\\\\n* Increase business opportunities\\\\r\\\\n* Access high-ticket tenders\\\\r\\\\n* Build credibility\\\\r\\\\n* Expand operations\\\\r\\\\n* Grow revenue faster\\\\r\\\\n\\\\r\\\\n\\\\r\\\\nRegister Today. Bid Smart. Win Bigger.\\\\r\\\\n\', \'uploads/blogs/blog_1778146937_708.jpg\', 1, \'Platform Updates\', NULL, \'published\', \'2026-05-07 09:43:06\', 14, \'2026-05-07 09:42:17\', \'2026-06-01 10:31:09\'),
(2, \'Why Transparency is the New Competitive Advantage for Security Agencies\', \'why-transparency-is-the-new-competitive-advantage-for-security-agencies-cc266\', NULL, \'Transparency Builds Trust Faster Than Reputation\\\\r\\\\n\\\\r\\\\nIn today’s security industry, clients are no longer choosing agencies based only on years in business or market reputation. They want proof, visibility, and verified compliance before awarding contracts.\\\\r\\\\n\\\\r\\\\nModern businesses now prefer security partners who are transparent, technically capable, and compliance-ready from day one.\\\\r\\\\n\\\\r\\\\nTraditional security operations often struggle with:\\\\r\\\\n\\\\r\\\\n* Scattered information\\\\r\\\\n* Missing compliance documents\\\\r\\\\n* Unverified manpower\\\\r\\\\n* Delayed responses during audits and tenders\\\\r\\\\n* Lack of technical visibility\\\\r\\\\n\\\\r\\\\nThis creates uncertainty for clients and increases the chances of tender rejection.\\\\r\\\\n\\\\r\\\\nOn the other hand, modern security agencies are transforming the industry through transparency and digital verification. Agencies that provide verified compliance records, technical capability proof, background-verified manpower, and organized documentation are building trust much faster.\\\\r\\\\n\\\\r\\\\nTransparency is becoming a competitive advantage.\\\\r\\\\n\\\\r\\\\nWhen clients can instantly verify:\\\\r\\\\n\\\\r\\\\n* PSARA compliance\\\\r\\\\n* Labour law documentation\\\\r\\\\n* Background verification status\\\\r\\\\n* Technical capabilities\\\\r\\\\n* Training records\\\\r\\\\n* Operational readiness\\\\r\\\\n\\\\r\\\\nthey feel more confident in awarding contracts and long-term partnerships.\\\\r\\\\n\\\\r\\\\nThis shift is changing how tenders are evaluated. Today, clients are not just selecting the lowest-cost vendor — they are selecting the most reliable and transparent partner.\\\\r\\\\n\\\\r\\\\nAt GooseDock, we believe the future of the security industry belongs to agencies that are:\\\\r\\\\n\\\\r\\\\n* Verified\\\\r\\\\n* Compliant\\\\r\\\\n* Technically transparent\\\\r\\\\n* Digitally organized\\\\r\\\\n\\\\r\\\\nBy helping agencies centralize compliance, documentation, and operational visibility, GooseDock enables security businesses to build credibility faster and win more opportunities with confidence.\\\\r\\\\n\\\\r\\\\nBecause in the modern security industry:\\\\r\\\\nTransparency earns trust.\\\\r\\\\n\\\\r\\\\nTrust wins tenders.\\\\r\\\\n\\\\r\\\\nTechnology drives growth.\\\\r\\\\n\\\\r\\\\n\', \'uploads/blogs/blog_1780034446_752.jpg\', 1, \'General\', NULL, \'published\', \'2026-05-17 04:29:06\', 5, \'2026-05-17 04:29:06\', \'2026-06-05 12:02:18\')'];
$steps[] = ['table' => 'tenders', 'sql' => 'INSERT IGNORE INTO `tenders` (`id`, `public_id`, `client_id`, `title`, `security_type`, `tender_type`, `description`, `location`, `city`, `state`, `pincode`, `site_address`, `num_guards`, `shift_type`, `duty_type`, `duty_start_time`, `duty_end_time`, `special_req`, `value_min`, `value_max`, `start_date`, `duration_months`, `deadline`, `deadline_datetime`, `payment_terms`, `doc_path`, `is_high_ticket`, `status`, `admin_note`, `created_at`, `updated_at`) VALUES
(14, \'gdten2026266612\', 24, \'Permanent · Residential Security — Indore\', \'Residential Security\', \'permanent\', NULL, \'Indore\', \'Indore\', \'Madhya Pradesh\', NULL, NULL, 3, \'day\', \'\', \'09:00:00\', \'17:00:00\', \'[Permanent Basis (Monthwise) Payment Structure] · Food/Stay: Not Included · GST Excluded (agencies add separately)\\\\nSchedule (1 rows, 3 total guards):\\\\n · Row 1: 3 guards × ₹10,000/month × 1 months (8h shift) [Open-ended · monthly] = ₹30,000 /mo\\\\nTotal: ₹30,000\', 30000.00, 30000.00, \'2026-07-01\', 0, \'2026-06-15\', NULL, \'monthly\', NULL, 0, \'rejected\', \'\', \'2026-06-01 17:55:27\', \'2026-06-03 17:03:22\'),
(17, \'gdten2026447342\', 5, \'Temporary · Event Security — Bhopal\', \'Event Security\', \'temporary\', NULL, \'Bhopal\', \'Bhopal\', \'Madhya Pradesh\', \'451001\', NULL, 7, \'day\', \'\', \'09:00:00\', \'17:00:00\', \'[Temporary (Daywise) Payment Structure] · Food/Stay: Not Included · GST (18%) Included in Quote\\\\nSchedule (1 rows, 7 total guards):\\\\n · Row 1: 7 guards × ₹800/day × 14 days (8h shift) [2026-06-17 to 2026-06-30] = ₹78,400\\\\nTotal: ₹92,512\', 92512.00, 92512.00, \'2026-06-17\', 1, \'2026-06-26\', NULL, \'net_15\', NULL, 0, \'rejected\', \'\', \'2026-06-02 23:51:57\', \'2026-06-03 16:39:20\'),
(23, \'gdten2026923310\', 24, \'Permanent · Residential Security — Indore\', \'Residential Security\', \'permanent\', NULL, \'Indore\', \'Indore\', \'Madhya Pradesh\', \'452012\', NULL, 2, \'day\', \'\', \'08:00:00\', \'16:00:00\', \'[Permanent Basis (Monthwise) Payment Structure] · Food/Stay: Not Included · GST Excluded (agencies add separately)\\\\nSchedule (2 rows, 2 total guards):\\\\n · Row 1: 1 guards × ₹15,000/month × 1 months (8h shift, 08:00 AM-04:00 PM) [Open-ended · monthly] = ₹15,000 /mo\\\\n · Row 2: 1 guards × ₹15,000/month × 1 months (8h shift, 08:00 AM-04:00 PM) [Open-ended · monthly] = ₹15,000 /mo\\\\nTotal: ₹30,000\', 30000.00, 30000.00, \'2026-07-01\', 0, \'2026-06-20\', NULL, \'monthly\', NULL, 0, \'pending\', NULL, \'2026-06-05 21:01:32\', \'2026-06-05 21:01:32\')'];
$steps[] = ['table' => 'notifications', 'sql' => 'INSERT IGNORE INTO `notifications` (`id`, `user_id`, `message`, `type`, `link`, `is_read`, `created_at`) VALUES
(3, 5, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 1, \'2026-05-06 12:52:14\'),
(4, 5, \'dsgdrh\\\\n\\\\nxdgdhdsfhdshfdh\', \'\', NULL, 1, \'2026-05-06 13:05:42\'),
(5, 6, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 1, \'2026-05-06 13:12:27\'),
(6, 6, \'dsgdrh\\\\n\\\\nO Certified Yes/No moved up\\\\r\\\\nPehle: ISO Certified Yes/No was inside Credentials & Compliance card (separate full-width row).\\\\r\\\\n\\\\r\\\\nAb: ISO Certified Yes/No sits right next to MSME / Udhyam in Basic Details, in the same Yes/No toggle row alongside Training Center + Govt Experience + MSME. So all 4 binary credentials (Training Center / Govt Experience / MSME / ISO) are in one clean grid.\', \'\', NULL, 1, \'2026-05-06 14:18:29\'),
(10, 5, \'Your tender \\\\\'Permanent · Unarmed Guard — Indore\\\\\' is now live!\', \'tender_approved\', \'https://goosedock.com/client/my_tenders.php\', 1, \'2026-05-10 08:57:49\'),
(11, 5, \'New bid received for \\\\"Permanent · Unarmed Guard — Indore\\\\" from Agency #E67C.\', \'bid_received\', \'https://goosedock.com/client/view_bids.php?tender_id=1\', 1, \'2026-05-10 09:01:27\'),
(12, 5, \'You accepted a bid from Agency #E67C for \\\\\'Permanent · Unarmed Guard — Indore\\\\\'. Admin approval pending.\', \'deal_approved\', \'https://goosedock.com/payment_confirmation.php?tender_id=1\', 1, \'2026-05-10 09:10:10\'),
(13, 6, \'Your deal for \\\\"Permanent · Unarmed Guard — Indore\\\\" is approved. Commission of ₹540 is due.\', \'payment_due\', \'https://goosedock.com/payment_confirmation.php?tender_id=1\', 1, \'2026-05-10 09:11:18\'),
(14, 1, \'Agency uploaded payment proof for Deal #1. Please verify.\', \'payment_due\', \'https://goosedock.com/admin/approve_deals.php\', 0, \'2026-05-10 09:18:39\'),
(15, 6, \'Your payment for \\\\"Permanent · Unarmed Guard — Indore\\\\" has been verified by admin. Thank you!\', \'other_party_paid\', \'https://goosedock.com/payment_confirmation.php?tender_id=1\', 1, \'2026-05-10 09:20:08\'),
(22, 1, \'Agency uploaded payment proof for Deal #2. Please verify.\', \'payment_due\', \'https://goosedock.com/admin/approve_deals.php\', 0, \'2026-05-10 10:11:42\'),
(29, 5, \'Your tender \\\\\'Permanent · Bank Security — Indore\\\\\' is now live!\', \'tender_approved\', \'https://goosedock.com/client/my_tenders.php\', 1, \'2026-05-10 18:16:11\'),
(30, 5, \'New bid received for \\\\"Permanent · Bank Security — Indore\\\\" from Agency #E67C.\', \'bid_received\', \'https://goosedock.com/client/view_bids.php?tender_id=3\', 1, \'2026-05-10 18:26:52\'),
(31, 5, \'You accepted a bid from Agency #E67C for \\\\\'Permanent · Bank Security — Indore\\\\\'. Admin approval pending.\', \'deal_approved\', \'https://goosedock.com/payment_confirmation.php?tender_id=3\', 1, \'2026-05-10 18:28:48\'),
(32, 5, \'Your tender \\\\\'Permanent · Retail Security — Indore\\\\\' is now live!\', \'tender_approved\', \'https://goosedock.com/client/my_tenders.php\', 1, \'2026-05-11 18:59:13\'),
(33, 5, \'New bid received for \\\\"Permanent · Retail Security — Indore\\\\" from Agency #E67C.\', \'bid_received\', \'https://goosedock.com/client/view_bids.php?tender_id=4\', 1, \'2026-05-12 04:48:24\'),
(34, 5, \'Your tender \\\\\'Temporary · Armed Guard — West Nimar\\\\\' is now live!\', \'tender_approved\', \'https://goosedock.com/client/my_tenders.php\', 1, \'2026-05-12 05:13:18\'),
(35, 11, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 0, \'2026-05-13 07:48:44\'),
(36, 5, \'Your tender \\\\\'Permanent · Industrial Security — Indore\\\\\' is now live!\', \'tender_approved\', \'https://goosedock.com/client/my_tenders.php\', 1, \'2026-05-13 08:18:12\'),
(37, 12, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 0, \'2026-05-13 08:35:05\'),
(38, 13, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 0, \'2026-05-13 09:22:48\'),
(39, 14, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 0, \'2026-05-13 11:54:39\'),
(40, 6, \'Your account has been upgraded to Premium. Enjoy unlimited access!\', \'premium_upgraded\', NULL, 1, \'2026-05-13 12:38:51\'),
(41, 5, \'New bid received for \\\\"Permanent · Industrial Security — Indore\\\\" from Agency #E67C.\', \'bid_received\', \'https://goosedock.com/client/view_bids.php?tender_id=7\', 1, \'2026-05-13 12:44:27\'),
(42, 15, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 0, \'2026-05-13 18:13:47\'),
(43, 17, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 1, \'2026-05-19 13:00:09\'),
(45, 5, \'New bid received for \\\\"Permanent · Industrial Security — Indore\\\\" from Agency #28D0.\', \'bid_received\', \'https://goosedock.com/client/view_bids.php?tender_id=7\', 1, \'2026-05-19 13:39:26\'),
(49, 5, \'New bid received for \\\\"Permanent · Industrial Security — Indore\\\\" from Agency #28D0.\', \'bid_received\', \'https://goosedock.com/client/view_bids.php?tender_id=7\', 1, \'2026-05-19 14:55:24\'),
(50, 17, \'Your account has been upgraded to Premium. Enjoy unlimited access!\', \'premium_upgraded\', NULL, 1, \'2026-05-21 15:43:02\'),
(55, 17, \'Your account has been upgraded to Premium. Enjoy unlimited access!\', \'premium_upgraded\', NULL, 1, \'2026-05-23 14:33:29\'),
(63, 5, \'Your tender \\\\\'Permanent · VIP Protection — Indore\\\\\' is now live!\', \'tender_approved\', \'https://goosedock.com/client/my_tenders.php\', 1, \'2026-05-26 13:10:53\'),
(64, 5, \'New bid received for \\\\"Permanent · VIP Protection — Indore\\\\" from Agency #E67C.\', \'bid_received\', \'https://goosedock.com/client/view_bids.php?tender_id=12\', 1, \'2026-05-26 13:11:40\'),
(65, 5, \'You accepted a bid from Agency #E67C for \\\\\'Permanent · VIP Protection — Indore\\\\\'. Admin approval pending.\', \'deal_approved\', \'https://goosedock.com/payment_confirmation.php?tender_id=12\', 1, \'2026-05-26 13:43:13\'),
(66, 5, \'You accepted a bid from Agency #28D0 for \\\\\'Permanent · Industrial Security — Indore\\\\\'. Admin approval pending.\', \'deal_approved\', \'https://goosedock.com/payment_confirmation.php?tender_id=7\', 1, \'2026-05-26 13:59:43\'),
(68, 20, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 0, \'2026-05-28 12:19:21\'),
(70, 20, \'update\\\\n\\\\nplease update your id for better bid participation\', \'\', NULL, 0, \'2026-05-29 11:25:44\'),
(71, 17, \'UPDATE\\\\n\\\\nPlease verify all details\', \'\', \'https://www.goosedock.com/\', 1, \'2026-05-29 11:26:31\'),
(74, 22, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 0, \'2026-05-30 17:34:15\'),
(76, 17, \'Congratulations! Client #266A accepted your bid for \\\\\'Temporary · Unarmed Guard — Indore\\\\\'. Admin approval pending.\', \'bid_accepted\', \'https://goosedock.com/payment_confirmation.php?tender_id=9\', 1, \'2026-06-01 10:37:27\'),
(77, 1, \'New deal accepted for \\\\\'Temporary · Unarmed Guard — Indore\\\\\' — ₹19,000. Awaiting your approval.\', \'deal_approved\', \'https://goosedock.com/admin/approve_deals.php\', 0, \'2026-06-01 10:37:27\'),
(78, 23, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 0, \'2026-06-01 13:23:50\'),
(79, 24, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 1, \'2026-06-01 17:41:10\'),
(80, 20, \'Hello Sir\\\\n\\\\nPlease Complete Your Profile as new tenders are going to come\', \'\', NULL, 0, \'2026-06-01 17:43:41\'),
(81, 20, \'Hello Sir\\\\n\\\\nPlease Complete Your Profile as new tenders are going to come\', \'\', NULL, 0, \'2026-06-01 17:43:43\'),
(85, 17, \'2e3rjh3ieurjh3ier\\\\n\\\\nhiiii\\\\r\\\\ne2wde3d3edf\\\\r\\\\n3erf3ref3rf3rf\\\\r\\\\n3rf3rf3r\\\\r\\\\nf3\\\\r\\\\nrf\\\\r\\\\n3rf\\\\r\\\\n3r\\\\r\\\\nf\\\\r\\\\n3rf\\\\r\\\\n3\\\\r\\\\nf3\\\\r\\\\nf\\\\r\\\\n3f\\\\r\\\\n3\\\\r\\\\nrf\\\\r\\\\n3r\\\\r\\\\nf3rdf\', \'\', \'https://goosedock.com/profile/agency.php?id=7DBMOMHD8PWRA2AN\', 1, \'2026-06-01 18:15:28\'),
(86, 17, \'2e3rjh3ieurjh3ier\\\\n\\\\nhiiii\\\\r\\\\ne2wde3d3edf\\\\r\\\\n3erf3ref3rf3rf\\\\r\\\\n3rf3rf3r\\\\r\\\\nf3\\\\r\\\\nrf\\\\r\\\\n3rf\\\\r\\\\n3r\\\\r\\\\nf\\\\r\\\\n3rf\\\\r\\\\n3\\\\r\\\\nf3\\\\r\\\\nf\\\\r\\\\n3f\\\\r\\\\n3\\\\r\\\\nrf\\\\r\\\\n3r\\\\r\\\\nf3rdf\', \'\', \'https://goosedock.com/profile/agency.php?id=7DBMOMHD8PWRA2AN\', 1, \'2026-06-01 18:15:30\'),
(87, 17, \'2e3rjh3ieurjh3ier\\\\n\\\\nhiiii\\\\r\\\\ne2wde3d3edf\\\\r\\\\n3erf3ref3rf3rf\\\\r\\\\n3rf3rf3r\\\\r\\\\nf3\\\\r\\\\nrf\\\\r\\\\n3rf\\\\r\\\\n3r\\\\r\\\\nf\\\\r\\\\n3rf\\\\r\\\\n3\\\\r\\\\nf3\\\\r\\\\nf\\\\r\\\\n3f\\\\r\\\\n3\\\\r\\\\nrf\\\\r\\\\n3r\\\\r\\\\nf3rdf\', \'\', \'https://goosedock.com/profile/agency.php?id=7DBMOMHD8PWRA2AN\', 1, \'2026-06-01 18:15:32\'),
(88, 17, \'2e3rjh3ieurjh3ier\\\\n\\\\nhiiii\\\\r\\\\ne2wde3d3edf\\\\r\\\\n3erf3ref3rf3rf\\\\r\\\\n3rf3rf3r\\\\r\\\\nf3\\\\r\\\\nrf\\\\r\\\\n3rf\\\\r\\\\n3r\\\\r\\\\nf\\\\r\\\\n3rf\\\\r\\\\n3\\\\r\\\\nf3\\\\r\\\\nf\\\\r\\\\n3f\\\\r\\\\n3\\\\r\\\\nrf\\\\r\\\\n3r\\\\r\\\\nf3rdf\', \'\', \'https://goosedock.com/profile/agency.php?id=7DBMOMHD8PWRA2AN\', 1, \'2026-06-01 18:15:33\'),
(89, 17, \'dfftgergteter\', \'\', NULL, 1, \'2026-06-01 18:45:14\'),
(90, 17, \'dfftgergteter\', \'\', NULL, 1, \'2026-06-01 18:45:55\'),
(91, 5, \'Your tender \\\\\'Permanent · Unarmed Guard — Khargone\\\\\' is now live!\', \'tender_approved\', \'http://localhost/goose6th/client/my_tenders.php\', 1, \'2026-06-02 13:32:01\'),
(92, 5, \'New bid received for \\\\"Permanent · Unarmed Guard — Khargone\\\\" from Agency #E67C.\', \'bid_received\', \'http://localhost/goose6th/client/view_bids.php?tender_id=15\', 1, \'2026-06-02 13:33:13\'),
(94, 5, \'Your tender \\\\\'Permanent · Armed Guard — Indore\\\\\' is now live!\', \'tender_approved\', \'https://goosedock.com/client/my_tenders.php\', 1, \'2026-06-03 15:43:33\'),
(95, 5, \'New bid received for \\\\"Permanent · Armed Guard — Indore\\\\" from Agency #E67C.\', \'bid_received\', \'https://goosedock.com/client/view_bids.php?tender_id=18\', 0, \'2026-06-03 15:58:10\'),
(100, 25, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 1, \'2026-06-04 15:49:57\'),
(103, 5, \'New bid received for \\\\"Permanent · Unarmed Guard — Khargone\\\\" from Agency #28D0.\', \'bid_received\', \'https://goosedock.com/client/view_bids.php?tender_id=15\', 0, \'2026-06-05 13:11:08\'),
(104, 25, \'UPDATE\\\\n\\\\nHello Sir,\\\\r\\\\n\\\\r\\\\nAs per your call regarding your tender participation, we discussed the matter with our technical team. We would like to inform you that the client has withdrawn/deleted the bid due to certain reasons.\\\\r\\\\n\\\\r\\\\nAs a goodwill gesture, we are providing the equivalent bid quantity to you free of charge.\\\\r\\\\n\\\\r\\\\nThank you for your understanding and continued support.\\\\r\\\\n\\\\r\\\\nThanks & Regards,\\\\r\\\\nTeam GooseDock\', \'\', NULL, 1, \'2026-06-06 13:00:20\'),
(105, 28, \'Your account has been verified. You can now log in.\', \'account_verified\', \'https://goosedock.com/index.php\', 1, \'2026-06-06 15:19:55\'),
(107, 5, \'New bid received for \\\\"Permanent · Unarmed Guard — Khargone\\\\" from Agency #4339.\', \'bid_received\', \'https://goosedock.com/client/view_bids.php?tender_id=15\', 0, \'2026-06-06 15:49:10\')'];
$steps[] = ['table' => 'audit_log', 'sql' => 'INSERT IGNORE INTO `audit_log` (`id`, `admin_id`, `action`, `target_type`, `target_id`, `notes`, `ip_address`, `timestamp`) VALUES
(1, 1, \'confirm_vendor_payment\', \'user\', 2, NULL, \'106.222.217.157\', \'2026-05-06 11:57:44\'),
(2, 1, \'verify_user\', \'user\', 2, NULL, \'106.222.217.157\', \'2026-05-06 11:57:56\'),
(3, 1, \'verify_user\', \'user\', 5, NULL, \'106.222.217.157\', \'2026-05-06 12:52:12\'),
(4, 1, \'send_notification\', \'user\', 5, \'dsgdrh\\\\n\\\\nxdgdhdsfhdshfdh\', \'106.222.217.157\', \'2026-05-06 13:05:42\'),
(5, 1, \'verify_user\', \'user\', 6, NULL, \'106.222.217.157\', \'2026-05-06 13:12:25\'),
(6, 1, \'send_notification\', \'user\', 6, \'dsgdrh\\\\n\\\\nO Certified Yes/No moved up\\\\r\\\\nPehle: ISO Certified Yes/No was inside Credentials & Compliance card (separate full-width row).\\\\r\\\\n\\\\r\\\\nAb: ISO Certified Yes/No sits right next to MSME / Udhyam in Basic Details, in the same Yes/No toggle row alongside Training Center + Govt Experience + MSME. So all 4 binary credentials (Training Center / Govt Experience / MSME / ISO) are in one clean grid.\', \'106.222.217.157\', \'2026-05-06 14:18:29\'),
(7, 1, \'verify_user\', \'user\', 7, NULL, \'106.222.216.16\', \'2026-05-06 18:14:35\'),
(8, 1, \'send_notification\', \'user\', 7, \'hello love\\\\n\\\\nhow are you i am fine tahnkyou\', \'106.222.216.16\', \'2026-05-06 18:15:13\'),
(9, 1, \'verify_user\', \'user\', 8, NULL, \'106.222.213.175\', \'2026-05-07 07:04:49\'),
(10, 1, \'approve_tender\', \'tender\', 1, NULL, \'106.219.86.57\', \'2026-05-10 08:57:49\'),
(11, 1, \'approve_deal\', \'deal\', 1, NULL, \'106.219.86.57\', \'2026-05-10 09:11:18\'),
(12, 1, \'verify_user\', \'user\', 9, NULL, \'49.43.5.167\', \'2026-05-10 09:49:53\'),
(13, 1, \'approve_tender\', \'tender\', 2, NULL, \'49.43.5.167\', \'2026-05-10 09:57:08\'),
(14, 1, \'verify_user\', \'user\', 10, NULL, \'49.43.5.167\', \'2026-05-10 10:03:44\'),
(15, 1, \'approve_deal\', \'deal\', 2, NULL, \'49.43.5.167\', \'2026-05-10 10:08:36\'),
(16, 1, \'confirm_agency_payment\', \'deal\', 2, NULL, \'49.43.5.167\', \'2026-05-10 10:12:00\'),
(17, 1, \'confirm_agency_payment\', \'deal\', 2, NULL, \'49.43.5.167\', \'2026-05-10 10:12:06\'),
(18, 1, \'approve_tender\', \'tender\', 3, NULL, \'106.219.86.57\', \'2026-05-10 18:16:11\'),
(19, 1, \'approve_tender\', \'tender\', 4, NULL, \'106.219.85.210\', \'2026-05-11 18:59:13\'),
(20, 1, \'approve_tender\', \'tender\', 5, NULL, \'106.219.85.210\', \'2026-05-12 05:13:18\'),
(21, 1, \'verify_user\', \'user\', 11, NULL, \'106.222.212.186\', \'2026-05-13 07:48:42\'),
(22, 1, \'approve_tender\', \'tender\', 7, NULL, \'106.219.87.167\', \'2026-05-13 08:18:12\'),
(23, 1, \'delete_user\', \'user\', 8, \'Deleted client Aakash <pickshieldmarketing@gmail.com>\', \'106.222.212.186\', \'2026-05-13 08:23:37\'),
(24, 1, \'delete_user\', \'user\', 2, \'Deleted vendor Rakesh Mehra <pickshield@gmail.com>\', \'106.222.212.186\', \'2026-05-13 08:23:43\'),
(25, 1, \'verify_user\', \'user\', 12, NULL, \'106.222.212.186\', \'2026-05-13 08:35:02\'),
(26, 1, \'verify_user\', \'user\', 13, NULL, \'106.222.212.186\', \'2026-05-13 09:22:46\'),
(27, 1, \'verify_user\', \'user\', 14, NULL, \'106.222.212.186\', \'2026-05-13 11:54:37\'),
(28, 1, \'upgrade_user\', \'user\', 6, NULL, \'106.219.84.12\', \'2026-05-13 12:38:51\'),
(29, 1, \'verify_user\', \'user\', 15, NULL, \'106.219.84.12\', \'2026-05-13 18:13:45\'),
(30, 1, \'verify_user\', \'user\', 17, NULL, \'106.222.212.57\', \'2026-05-19 13:00:07\'),
(31, 1, \'verify_user\', \'user\', 16, NULL, \'106.222.212.57\', \'2026-05-19 13:00:15\'),
(32, 1, \'approve_tender\', \'tender\', 8, NULL, \'106.222.212.57\', \'2026-05-19 14:11:33\'),
(33, 1, \'approve_tender\', \'tender\', 8, NULL, \'106.222.212.57\', \'2026-05-19 14:11:34\'),
(34, 1, \'upgrade_user\', \'user\', 17, NULL, \'106.222.219.125\', \'2026-05-21 15:43:02\'),
(35, 1, \'approve_tender\', \'tender\', 9, NULL, \'106.222.219.125\', \'2026-05-21 15:43:38\'),
(36, 1, \'approve_tender\', \'tender\', 10, NULL, \'106.222.213.198\', \'2026-05-21 16:58:27\'),
(37, 1, \'upgrade_user\', \'user\', 17, NULL, \'103.113.228.34\', \'2026-05-23 14:33:29\'),
(38, 1, \'approve_tender\', \'tender\', 11, NULL, \'152.59.47.205\', \'2026-05-25 12:13:48\'),
(39, 1, \'verify_user\', \'user\', 19, NULL, \'152.59.47.205\', \'2026-05-25 12:14:05\'),
(40, 1, \'verify_user\', \'user\', 18, NULL, \'152.59.47.205\', \'2026-05-25 12:14:16\'),
(41, 1, \'approve_tender\', \'tender\', 12, NULL, \'106.219.87.213\', \'2026-05-26 13:10:53\'),
(42, 1, \'verify_user\', \'user\', 20, NULL, \'106.222.212.230\', \'2026-05-28 12:19:20\'),
(43, 1, \'upgrade_user\', \'user\', 19, NULL, \'106.222.212.230\', \'2026-05-28 12:19:33\'),
(44, 1, \'send_notification\', \'user\', 20, \'update\\\\n\\\\nplease update your id for better bid participation\', \'106.222.212.230\', \'2026-05-29 11:25:44\'),
(45, 1, \'send_notification\', \'user\', 17, \'UPDATE\\\\n\\\\nPlease verify all details\', \'106.222.212.230\', \'2026-05-29 11:26:31\'),
(46, 1, \'verify_user\', \'user\', 21, NULL, \'106.222.219.42\', \'2026-05-29 16:23:55\'),
(47, 1, \'delete_user\', \'user\', 21, \'Deleted client Ishan Jhawar <ramtronics91@gmail.com>\', \'106.222.219.80\', \'2026-05-29 23:01:30\'),
(48, 1, \'verify_user\', \'user\', 22, NULL, \'106.222.217.74\', \'2026-05-30 17:34:06\'),
(49, 1, \'verify_user\', \'user\', 23, NULL, \'106.222.216.206\', \'2026-06-01 13:23:48\'),
(50, 1, \'verify_user\', \'user\', 24, NULL, \'106.222.219.108\', \'2026-06-01 17:41:08\'),
(51, 1, \'delete_user\', \'user\', 9, \'Deleted client Nihal jain <jain13nihal@gmail.com>\', \'106.222.219.108\', \'2026-06-01 17:42:07\'),
(52, 1, \'send_notification\', \'user\', 20, \'Hello Sir\\\\n\\\\nPlease Complete Your Profile as new tenders are going to come\', \'106.222.219.108\', \'2026-06-01 17:43:41\'),
(53, 1, \'send_notification\', \'user\', 20, \'Hello Sir\\\\n\\\\nPlease Complete Your Profile as new tenders are going to come\', \'106.222.219.108\', \'2026-06-01 17:43:43\'),
(54, 1, \'approve_tender\', \'tender\', 13, NULL, \'106.222.219.108\', \'2026-06-01 17:50:59\'),
(55, 1, \'send_notification\', \'user\', 19, \'hiii\', \'106.222.219.108\', \'2026-06-01 18:13:05\'),
(56, 1, \'send_notification\', \'user\', 17, \'2e3rjh3ieurjh3ier\\\\n\\\\nhiiii\\\\r\\\\ne2wde3d3edf\\\\r\\\\n3erf3ref3rf3rf\\\\r\\\\n3rf3rf3r\\\\r\\\\nf3\\\\r\\\\nrf\\\\r\\\\n3rf\\\\r\\\\n3r\\\\r\\\\nf\\\\r\\\\n3rf\\\\r\\\\n3\\\\r\\\\nf3\\\\r\\\\nf\\\\r\\\\n3f\\\\r\\\\n3\\\\r\\\\nrf\\\\r\\\\n3r\\\\r\\\\nf3rdf\', \'106.222.219.108\', \'2026-06-01 18:15:28\'),
(57, 1, \'send_notification\', \'user\', 17, \'2e3rjh3ieurjh3ier\\\\n\\\\nhiiii\\\\r\\\\ne2wde3d3edf\\\\r\\\\n3erf3ref3rf3rf\\\\r\\\\n3rf3rf3r\\\\r\\\\nf3\\\\r\\\\nrf\\\\r\\\\n3rf\\\\r\\\\n3r\\\\r\\\\nf\\\\r\\\\n3rf\\\\r\\\\n3\\\\r\\\\nf3\\\\r\\\\nf\\\\r\\\\n3f\\\\r\\\\n3\\\\r\\\\nrf\\\\r\\\\n3r\\\\r\\\\nf3rdf\', \'106.222.219.108\', \'2026-06-01 18:15:30\'),
(58, 1, \'send_notification\', \'user\', 17, \'2e3rjh3ieurjh3ier\\\\n\\\\nhiiii\\\\r\\\\ne2wde3d3edf\\\\r\\\\n3erf3ref3rf3rf\\\\r\\\\n3rf3rf3r\\\\r\\\\nf3\\\\r\\\\nrf\\\\r\\\\n3rf\\\\r\\\\n3r\\\\r\\\\nf\\\\r\\\\n3rf\\\\r\\\\n3\\\\r\\\\nf3\\\\r\\\\nf\\\\r\\\\n3f\\\\r\\\\n3\\\\r\\\\nrf\\\\r\\\\n3r\\\\r\\\\nf3rdf\', \'106.222.219.108\', \'2026-06-01 18:15:32\'),
(59, 1, \'send_notification\', \'user\', 17, \'2e3rjh3ieurjh3ier\\\\n\\\\nhiiii\\\\r\\\\ne2wde3d3edf\\\\r\\\\n3erf3ref3rf3rf\\\\r\\\\n3rf3rf3r\\\\r\\\\nf3\\\\r\\\\nrf\\\\r\\\\n3rf\\\\r\\\\n3r\\\\r\\\\nf\\\\r\\\\n3rf\\\\r\\\\n3\\\\r\\\\nf3\\\\r\\\\nf\\\\r\\\\n3f\\\\r\\\\n3\\\\r\\\\nrf\\\\r\\\\n3r\\\\r\\\\nf3rdf\', \'106.222.219.108\', \'2026-06-01 18:15:33\'),
(60, 1, \'send_notification\', \'user\', 17, \'dfftgergteter\', \'106.222.219.108\', \'2026-06-01 18:45:14\'),
(61, 1, \'send_notification\', \'user\', 17, \'dfftgergteter\', \'106.222.219.108\', \'2026-06-01 18:45:55\'),
(62, 1, \'approve_tender\', \'tender\', 15, NULL, \'::1\', \'2026-06-02 13:32:01\'),
(63, 1, \'approve_tender\', \'tender\', 18, NULL, \'106.219.87.37\', \'2026-06-03 15:43:33\'),
(64, 1, \'approve_tender\', \'tender\', 19, NULL, \'106.222.216.177\', \'2026-06-03 16:24:28\'),
(65, 1, \'reject_tender\', \'tender\', 17, NULL, \'106.222.216.177\', \'2026-06-03 16:39:20\'),
(66, 1, \'approve_tender\', \'tender\', 21, NULL, \'106.222.216.177\', \'2026-06-03 16:46:26\'),
(67, 1, \'reject_tender\', \'tender\', 16, NULL, \'106.222.216.177\', \'2026-06-03 17:03:14\'),
(68, 1, \'reject_tender\', \'tender\', 14, NULL, \'106.222.216.177\', \'2026-06-03 17:03:22\'),
(69, 1, \'verify_user\', \'user\', 25, NULL, \'152.58.56.189\', \'2026-06-04 15:49:55\'),
(70, 1, \'send_notification\', \'user\', 16, \'ertertt\\\\n\\\\nererrettgertert\', \'106.222.212.197\', \'2026-06-05 13:09:32\'),
(71, 1, \'reject_tender\', \'tender\', 25, NULL, \'106.222.219.57\', \'2026-06-06 11:13:49\'),
(72, 1, \'delete_user\', \'user\', 27, \'Deleted agency xyz <mukesh4619147@gmail.com>\', \'106.222.219.57\', \'2026-06-06 12:37:10\'),
(73, 1, \'send_notification\', \'user\', 25, \'UPDATE\\\\n\\\\nHello Sir,\\\\r\\\\n\\\\r\\\\nAs per your call regarding your tender participation, we discussed the matter with our technical team. We would like to inform you that the client has withdrawn/deleted the bid due to certain reasons.\\\\r\\\\n\\\\r\\\\nAs a goodwill gesture, we are providing the equivalent bid quantity to you free of charge.\\\\r\\\\n\\\\r\\\\nThank you for your understanding and continued support.\\\\r\\\\n\\\\r\\\\nThanks & Regards,\\\\r\\\\nTeam GooseDock\', \'106.222.219.57\', \'2026-06-06 13:00:20\'),
(74, 1, \'verify_user\', \'user\', 28, NULL, \'106.222.219.57\', \'2026-06-06 15:19:53\'),
(75, 1, \'verify_user\', \'user\', 26, NULL, \'106.222.219.57\', \'2026-06-06 15:21:21\'),
(76, 1, \'reject_tender\', \'tender\', 26, NULL, \'106.222.219.57\', \'2026-06-06 15:51:09\'),
(77, 1, \'delete_user\', \'user\', 29, \'Deleted vendor Xyz <mukteshabc1307@gmail.com>\', \'106.222.219.57\', \'2026-06-06 16:03:11\'),
(78, 1, \'delete_user\', \'user\', 18, \'Deleted vendor rttrtr <dfgfxhcg@gmail.com>\', \'106.222.219.57\', \'2026-06-06 16:03:25\')'];
$steps[] = ['table' => 'payments', 'sql' => 'INSERT IGNORE INTO `payments` (`id`, `user_id`, `type`, `amount`, `status`, `method`, `reference`, `note`, `admin_note`, `created_at`, `confirmed_at`, `confirmed_by`) VALUES
(45, 17, \'commission\', 300.00, \'confirmed\', \'upi\', \'rfrf4\', NULL, NULL, \'2026-06-05 12:19:11\', \'2026-06-05 12:19:11\', 1)'];
$steps[] = ['table' => 'upgrade_requests', 'sql' => 'INSERT IGNORE INTO `upgrade_requests` (`id`, `user_id`, `current_plan`, `notes`, `status`, `created_at`) VALUES
(1, 6, \'normal\', NULL, \'approved\', \'2026-05-13 09:06:59\'),
(2, 17, \'normal\', NULL, \'approved\', \'2026-05-19 14:57:25\'),
(3, 17, \'normal\', NULL, \'approved\', \'2026-05-21 17:02:05\')'];
$steps[] = ['table' => 'password_resets', 'sql' => 'INSERT IGNORE INTO `password_resets` (`id`, `user_id`, `token`, `expires_at`, `used_at`, `created_at`) VALUES
(1, 6, \'5a2a922d6230d7c96644e88d090ae2ece3038daa83ac11f647d665a37b4bddcf\', \'2026-05-10 10:42:53\', \'2026-05-10 09:43:02\', \'2026-05-10 09:42:53\'),
(2, 6, \'834bfc3c9b6cb09e4170bd15544035c8254003fd633778544b306391bdd7e8aa\', \'2026-05-10 10:43:02\', NULL, \'2026-05-10 09:43:02\'),
(4, 17, \'fead6577ef20280f86c86b5e134440a4d3a9c22c13d5b2cf548732db05bbecec\', \'2026-05-30 15:45:59\', \'2026-05-30 17:41:21\', \'2026-05-30 14:45:59\'),
(5, 17, \'32ce90cd2d509b7b333294c27fcb850300542d3692a84ca1a7412df0b31ffaff\', \'2026-05-30 18:41:21\', \'2026-06-06 16:08:21\', \'2026-05-30 17:41:21\'),
(6, 23, \'1155f7e5b041a3f0c0a4fc6accf8402b933f654db95367c47e8c6f41393209a3\', \'2026-05-30 20:35:59\', NULL, \'2026-05-30 19:35:59\'),
(7, 25, \'72055dcecffcfe3f349da13421345064359fc020eccb2a597fc0c0e3243b72cb\', \'2026-06-03 19:57:33\', \'2026-06-03 18:58:44\', \'2026-06-03 18:57:33\'),
(8, 17, \'de07ebd87f07edd127c4bff88f4d569adfc90dfc1c80fb46461754b63049734e\', \'2026-06-06 17:08:21\', \'2026-06-06 16:09:08\', \'2026-06-06 16:08:21\'),
(9, 30, \'7a10caeae0abccf16532380f20df3087877a8706630b1ea8a72e29a01fb631a1\', \'2026-06-08 11:11:07\', \'2026-06-08 10:12:28\', \'2026-06-08 10:11:07\')'];
$steps[] = ['table' => 'email_otps', 'sql' => 'INSERT IGNORE INTO `email_otps` (`id`, `email`, `otp`, `verified`, `created_at`, `expires_at`) VALUES
(1, \'shrayanktiwari29@gmail.com\', \'240346\', 1, \'2026-05-26 11:36:41\', \'2026-05-26 17:21:41\'),
(2, \'shrayanktiwari29@gmail.com\', \'101141\', 0, \'2026-05-26 11:36:53\', \'2026-05-26 17:21:53\'),
(3, \'1111111@gmail.com\', \'913542\', 0, \'2026-05-27 06:25:51\', \'2026-05-27 12:10:51\'),
(4, \'123@gmail.com\', \'753647\', 0, \'2026-05-27 06:55:56\', \'2026-05-27 12:40:56\'),
(5, \'mukesh4619147@gmail.com\', \'231302\', 1, \'2026-05-27 06:56:54\', \'2026-05-27 12:41:54\'),
(6, \'mukesh4619147@gmail.com\', \'856773\', 0, \'2026-05-27 06:58:17\', \'2026-05-27 12:43:17\'),
(7, \'mukesh4619147@gmail.com\', \'983292\', 1, \'2026-05-27 06:58:42\', \'2026-05-27 12:43:42\'),
(8, \'mukesh4619147@gmail.com\', \'165294\', 0, \'2026-05-27 07:01:30\', \'2026-05-27 12:46:30\'),
(9, \'4segrh@gmail.com\', \'867602\', 0, \'2026-05-28 13:21:25\', \'2026-05-28 19:06:25\'),
(10, \'4segrh@gmail.com\', \'309252\', 0, \'2026-05-28 13:21:41\', \'2026-05-28 19:06:41\'),
(11, \'4segrh@gmail.com\', \'472318\', 0, \'2026-05-28 13:21:48\', \'2026-05-28 19:06:48\'),
(12, \'fjygkuyguyfuo@gmail.com\', \'510864\', 0, \'2026-05-29 04:44:37\', \'2026-05-29 10:29:37\'),
(13, \'ramtronics91@gmail.com\', \'430064\', 1, \'2026-05-29 10:14:09\', \'2026-05-29 15:59:09\'),
(14, \'123@gmail.com\', \'902843\', 0, \'2026-05-30 09:19:05\', \'2026-05-30 15:04:05\'),
(15, \'123@gmail.com\', \'552871\', 0, \'2026-05-30 09:19:35\', \'2026-05-30 15:04:35\'),
(16, \'mukesh4619147@gmail.com\', \'388170\', 1, \'2026-05-30 09:20:14\', \'2026-05-30 15:05:14\'),
(17, \'shubham629@yahoo.in\', \'973470\', 1, \'2026-05-30 09:29:23\', \'2026-05-30 15:14:23\'),
(18, \'satyendras239@gmail.com\', \'827357\', 1, \'2026-05-30 13:39:26\', \'2026-05-30 19:24:26\')'];
$steps[] = ['table' => 'site_theme_colors', 'sql' => 'INSERT IGNORE INTO `site_theme_colors` (`id`, `token_name`, `hex_value`, `default_value`, `usage_label`, `display_order`, `updated_at`) VALUES
(1, \'color-terracotta\', \'#C1654A\', \'#C1654A\', \'Primary buttons, CTAs\', 1, \'2026-04-29 11:04:48\'),
(2, \'color-forest\', \'#2D4A3E\', \'#2D4A3E\', \'Navbar, footer, body text on light\', 2, \'2026-04-29 20:08:02\'),
(3, \'color-fern\', \'#4A7C65\', \'#4A7C65\', \'Hero sections, primary accents\', 3, \'2026-04-29 11:04:48\'),
(4, \'color-sage\', \'#6EA68A\', \'#6EA68A\', \'Icons, borders, secondary accents\', 4, \'2026-04-29 11:04:48\'),
(5, \'color-mint\', \'#A8C9B8\', \'#A8C9B8\', \'Tags, badges, hover highlights\', 5, \'2026-04-29 11:04:48\'),
(6, \'color-mist\', \'#D6EAE1\', \'#D6EAE1\', \'Card backgrounds, soft surfaces\', 6, \'2026-04-29 11:04:48\'),
(7, \'color-cream\', \'#F7F2EC\', \'#F7F2EC\', \'Page background, text on dark\', 7, \'2026-04-29 11:04:48\')'];
$steps[] = ['table' => 'site_theme_audit_log', 'sql' => 'INSERT IGNORE INTO `site_theme_audit_log` (`id`, `user_id`, `user_email`, `token_name`, `old_value`, `new_value`, `ip_address`, `user_agent`, `changed_at`) VALUES
(1, 1, \'admin@goosedock.com\', \'color-mist\', \'#D6EAE1\', \'#F0FFF8\', \'::1\', \'Mozilla/5.0 (Windows NT 10.0'];
$steps[] = ['table' => 'status_updates', 'sql' => 'INSERT IGNORE INTO `status_updates` (`id`, `admin_id`, `title`, `content`, `image_url`, `status_type`, `priority`, `is_active`, `expires_at`, `created_at`, `updated_at`) VALUES
(5, 1, \'Status · 02 May, 08:35\', \'\', \'https://goosedock.com/uploads/status_1777710939_763b84f5.jpg\', \'announcement\', \'normal\', 1, NULL, \'2026-05-02 08:35:39\', \'2026-05-19 08:18:20\'),
(8, 1, \'Status · 11 May, 07:31\', \'\', \'https://goosedock.com/uploads/status_1778484668_fa03826e.jpg\', \'announcement\', \'normal\', 1, NULL, \'2026-05-11 07:31:08\', \'2026-05-19 08:18:19\'),
(9, 1, \'Status · 17 May, 04:31\', \'\', \'https://goosedock.com/uploads/status_1778992306_74b34d2a.jpg\', \'announcement\', \'normal\', 1, NULL, \'2026-05-17 04:31:46\', \'2026-05-19 08:18:18\'),
(11, 1, \'Status · 23 May, 14:34\', \'\', \'https://goosedock.com/uploads/status_1779527083_48eed72f.jpg\', \'announcement\', \'normal\', 1, NULL, \'2026-05-23 09:04:43\', \'2026-05-23 09:04:43\')'];
$steps[] = ['table' => 'status_views', 'sql' => 'INSERT IGNORE INTO `status_views` (`id`, `status_id`, `user_id`, `viewed_at`) VALUES
(2, 5, 1, \'2026-05-06 11:56:44\'),
(7, 8, 6, \'2026-05-13 07:54:44\'),
(8, 8, 1, \'2026-05-13 09:15:18\'),
(15, 8, 5, \'2026-05-14 09:27:54\')'];

// ── New tables ────────────────────────────────────────────────────────────────
$steps[] = ['table' => 'CREATE admin_notifications', 'sql' => "CREATE TABLE IF NOT EXISTS `admin_notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `msg_type` enum('normal','warning','alert','success','information') NOT NULL DEFAULT 'information',
  `is_popup` tinyint(1) NOT NULL DEFAULT 1,
  `is_pinned` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('draft','sent') NOT NULL DEFAULT 'sent',
  `scheduled_at` datetime DEFAULT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_adn_status` (`status`,`scheduled_at`),
  KEY `idx_adn_created_by` (`created_by`),
  CONSTRAINT `fk_adn_admin` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"];

$steps[] = ['table' => 'CREATE admin_notification_recipients', 'sql' => "CREATE TABLE IF NOT EXISTS `admin_notification_recipients` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `notification_id` int(10) unsigned NOT NULL,
  `client_id` int(10) unsigned NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `is_dismissed` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_anr` (`notification_id`,`client_id`),
  KEY `idx_anr_client` (`client_id`,`is_read`,`is_dismissed`),
  CONSTRAINT `fk_anr_client` FOREIGN KEY (`client_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_anr_notif` FOREIGN KEY (`notification_id`) REFERENCES `admin_notifications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"];

$steps[] = ['table' => 'ADD premium columns to users', 'sql' => "ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `premium_start_date` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `premium_end_date` datetime DEFAULT NULL"];

// ── Run ───────────────────────────────────────────────────────────────────────
$ok = 0; $skip = 0; $fail = 0;
foreach ($steps as $step) {
    try {
        $affected = $db->exec($step['sql']);
        if ($affected === false) {
            echo "⚠ " . $step['table'] . " — no rows affected (already exists)\n";
            $skip++;
        } else {
            echo "✅ " . $step['table'] . " — " . $affected . " row(s) inserted/created\n";
            $ok++;
        }
    } catch (\Exception $e) {
        $msg = $e->getMessage();
        // Duplicate key = already exists = OK
        if (strpos($msg, '1062') !== false || strpos($msg, 'Duplicate') !== false) {
            echo "✅ " . $step['table'] . " — already up to date\n";
            $skip++;
        } else {
            echo "❌ " . $step['table'] . " — ERROR: " . $msg . "\n";
            $fail++;
        }
    }
}

$db->exec("SET FOREIGN_KEY_CHECKS=1");

echo "\n--- DONE: $ok inserted/created | $skip already existed | $fail failed ---\n";
echo "\nDELETE this file from Hostinger now!\n";
echo "</pre>";