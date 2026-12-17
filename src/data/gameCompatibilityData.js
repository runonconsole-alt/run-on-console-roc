// GAME COMPATIBILITY MATRIX - EXPANDED WITH CLASSIC, MODERN & UPCOMING 2025/2026 TITLES
export const GAME_COMPATIBILITY_DATA = [
  // 1. GRAND THEFT AUTO V (GTA 5 / GTA Online) - EXPLICIT USER HIGHLIGHT
  {
    id: "game-gta-5",
    gameTitle: "Grand Theft Auto V (GTA 5 & GTA Online)",
    era: "modern",
    eraLabel: "Modern Blockbuster",
    genre: "Open World Action Crime",
    platforms: [
      "PC (Steam/Epic/Rockstar)", 
      "PS5 (Expanded & Enhanced 4K High Refresh)", 
      "PS4 / PS4 Pro", 
      "PS3 (Original 2013)", 
      "Xbox Series X/S (Fidelity Ray Tracing Mode)", 
      "Xbox One / One X", 
      "Xbox 360", 
      "Steam Deck / Steam Deck OLED (Verified Handheld Performance)", 
      "ROG Ally / Legion Go (Full HD Handheld Performance)", 
      "Cloud (GeForce NOW via Boosteroid / Xbox Cloud)"
    ],
    minSpecs: "Intel Core 2 Quad Q6600 / 4GB RAM / NVIDIA 9800 GT 1GB / 110GB Storage",
    recommendedSpecs: "Core i5-12400F / 16GB RAM / RTX 3060 12GB / NVMe SSD",
    req: { min: { cpu: 2, gpu: 1.8, ram: 4 }, rec: { cpu: 4.5, gpu: 4.5, ram: 8 } },
    compatibilityVerdict: "Broadly Compatible across Multiple Hardware Platforms",
    recommendedGear: "Apex Pro Wireless Controller + 144Hz Gaming Monitor",
    categorySlug: "pc-handheld-pc",
    status: "Verified Platinum on All Devices",
    coverImage: "/images/battlestation_pc.jpg",
    lowEndAlternatives: "Play via GeForce NOW cloud streaming, or run GTA San Andreas / Vice City on ultra low-end PCs."
  },

  // 2. GRAND THEFT AUTO VI (GTA 6)
  {
    id: "game-up-1",
    gameTitle: "Grand Theft Auto VI (GTA 6)",
    era: "upcoming",
    eraLabel: "Out on PS5 and Xbox since 19 November 2026",
    genre: "Open World Action",
    platforms: ["PS5", "PS5 Pro", "Xbox Series X", "Xbox Series S"],
    minSpecs: "Not published: Rockstar has not announced a PC version",
    recommendedSpecs: "Not published",
    compatibilityVerdict: "PS5, PS5 Pro and Xbox Series X/S only; no PC version announced",
    recommendedGear: "custom-rtx4090-desktop RTX 4090 Battlestation + PS5 Pro DualSense Edge",
    categorySlug: "sony-playstation",
    status: "Released 19 November 2026",
    coverImage: "/images/hero_cod.jpg",
    lowEndAlternatives: "GTA V runs on far older PCs; for GTA 6 you need a PS5 or an Xbox Series console."
  },

  // ---- Released 2021-2025. Specs: the publishers' published PC requirements.
  // req: tier scores used by the checker (CPU/GPU tiers of the compatibility page, RAM in GB).
  {
    id: "game-hogwarts-legacy",
    gameTitle: "Hogwarts Legacy",
    era: "modern",
    eraLabel: "Released 2023",
    genre: "Open World Action RPG",
    platforms: ["PC (Steam/Epic)", "PS5", "Xbox Series X/S", "PS4", "Xbox One", "Nintendo Switch / Switch 2", "Steam Deck (Verified)"],
    minSpecs: "Intel Core i5-6600 / AMD Ryzen 5 1400 / 16GB RAM / GTX 960 4GB / RX 470 4GB / 85GB SSD",
    recommendedSpecs: "Intel Core i7-8700 / AMD Ryzen 5 3600 / 16GB RAM / GTX 1080 Ti / RX 5700 XT / 85GB SSD",
    req: { min: { cpu: 4.5, gpu: 4.5, ram: 16 }, rec: { cpu: 7, gpu: 7, ram: 16 } },
    compatibilityVerdict: "Runs on mid-range PCs; needs 16GB RAM and an SSD",
    recommendedGear: "1440p Gaming Monitor + Wireless Controller",
    categorySlug: "pc-handheld-pc",
    status: "Released February 2023",
    coverImage: "/images/battlestation_pc.jpg",
    lowEndAlternatives: "Available on Steam Deck, Switch and last-gen consoles; cloud streaming where the store offers it."
  },
  {
    id: "game-baldurs-gate-3",
    gameTitle: "Baldur's Gate 3",
    era: "modern",
    eraLabel: "Released 2023",
    genre: "Turn-Based RPG",
    platforms: ["PC (Steam/GOG)", "PS5", "Xbox Series X/S", "macOS", "Steam Deck (Verified)", "GeForce NOW"],
    minSpecs: "Intel Core i5-4690 / AMD FX 8350 / 8GB RAM / GTX 970 / RX 480 4GB / 150GB SSD",
    recommendedSpecs: "Intel Core i7-8700K / AMD Ryzen 5 3600 / 16GB RAM / RTX 2060 Super / RX 5700 XT / 150GB SSD",
    req: { min: { cpu: 4.5, gpu: 4.5, ram: 8 }, rec: { cpu: 7, gpu: 6, ram: 16 } },
    compatibilityVerdict: "Runs on most gaming PCs from the last 6 years; SSD required",
    recommendedGear: "Ergonomic Mouse + 27-inch 1440p Monitor",
    categorySlug: "pc-handheld-pc",
    status: "Released August 2023",
    coverImage: "/images/gaming_monitor.jpg",
    lowEndAlternatives: "Playable through GeForce NOW on older laptops."
  },
  {
    id: "game-starfield",
    gameTitle: "Starfield",
    era: "modern",
    eraLabel: "Released 2023",
    genre: "Space Action RPG",
    platforms: ["PC (Steam / Xbox App)", "Xbox Series X/S", "PS5", "Xbox Cloud Gaming (Game Pass Ultimate)"],
    minSpecs: "AMD Ryzen 5 2600X / Intel Core i7-6800K / 16GB RAM / RX 5700 / GTX 1070 Ti / 125GB SSD",
    recommendedSpecs: "AMD Ryzen 5 3600X / Intel Core i5-10600K / 16GB RAM / RX 6800 XT / RTX 2080 / 125GB SSD",
    req: { min: { cpu: 6, gpu: 6, ram: 16 }, rec: { cpu: 7, gpu: 8, ram: 16 } },
    compatibilityVerdict: "Demanding: needs a strong GPU and an SSD",
    recommendedGear: "Ultrawide Monitor + Xbox Wireless Controller",
    categorySlug: "microsoft-xbox",
    status: "Released September 2023",
    coverImage: "/images/streaming_vr_gear.jpg",
    lowEndAlternatives: "Xbox Cloud Gaming with Game Pass Ultimate streams it to older PCs, phones and TVs."
  },
  {
    id: "game-alan-wake-2",
    gameTitle: "Alan Wake 2",
    era: "modern",
    eraLabel: "Released 2023",
    genre: "Survival Horror",
    platforms: ["PC (Epic Games Store)", "PS5", "Xbox Series X/S", "GeForce NOW"],
    minSpecs: "Intel Core i5-7600K / AMD Ryzen 5 1600 / 16GB RAM / RTX 2060 / RX 6600 / 90GB SSD",
    recommendedSpecs: "AMD Ryzen 7 3700X / 16GB RAM / RTX 3070 / RX 6700 XT / 90GB SSD",
    req: { min: { cpu: 4.5, gpu: 6, ram: 16 }, rec: { cpu: 7, gpu: 8, ram: 16 } },
    compatibilityVerdict: "Needs a ray-tracing era graphics card (RTX 20 / RX 6000 or newer)",
    recommendedGear: "OLED Monitor + Headset for spatial audio",
    categorySlug: "pc-handheld-pc",
    status: "Released October 2023",
    coverImage: "/images/tactical_headset.jpg",
    lowEndAlternatives: "GeForce NOW streams it to PCs without a recent graphics card."
  },
  {
    id: "game-black-myth-wukong",
    gameTitle: "Black Myth: Wukong",
    era: "modern",
    eraLabel: "Released 2024",
    genre: "Action RPG",
    platforms: ["PC (Steam/Epic)", "PS5", "Xbox Series X/S", "GeForce NOW"],
    minSpecs: "Intel Core i5-8400 / AMD Ryzen 5 1600 / 16GB RAM / GTX 1060 6GB / RX 580 8GB / 130GB",
    recommendedSpecs: "Intel Core i7-9700 / AMD Ryzen 5 5500 / 16GB RAM / RTX 2060 / RX 5700 XT / 130GB SSD",
    req: { min: { cpu: 6, gpu: 4.5, ram: 16 }, rec: { cpu: 7, gpu: 6, ram: 16 } },
    compatibilityVerdict: "Runs on mid-range PCs; SSD strongly recommended",
    recommendedGear: "Controller + 144Hz Monitor",
    categorySlug: "sony-playstation",
    status: "Released August 2024",
    coverImage: "/images/pro_controller.jpg",
    lowEndAlternatives: "GeForce NOW streams it to older PCs and laptops."
  },
  {
    id: "game-helldivers-2",
    gameTitle: "Helldivers 2",
    era: "modern",
    eraLabel: "Released 2024",
    genre: "Co-op Third-Person Shooter",
    platforms: ["PC (Steam)", "PS5", "Xbox Series X/S"],
    minSpecs: "Intel Core i7-4790K / AMD Ryzen 5 1500X / 8GB RAM / GTX 1050 Ti / RX 470 / 100GB SSD",
    recommendedSpecs: "Intel Core i7-9700K / AMD Ryzen 7 3700X / 16GB RAM / RTX 2060 / RX 6600 XT / 100GB SSD",
    req: { min: { cpu: 4.5, gpu: 4.5, ram: 8 }, rec: { cpu: 7, gpu: 6, ram: 16 } },
    compatibilityVerdict: "Runs on most gaming PCs; CPU-heavy in big fights",
    recommendedGear: "Headset with mic for squad play",
    categorySlug: "sony-playstation",
    status: "Released February 2024",
    coverImage: "/images/hero_cod.jpg",
    lowEndAlternatives: "Lower the render scale and play at 1080p on entry graphics cards."
  },
  {
    id: "game-forza-horizon-5",
    gameTitle: "Forza Horizon 5",
    era: "modern",
    eraLabel: "Released 2021",
    genre: "Open World Racing",
    platforms: ["PC (Steam / Xbox App)", "Xbox Series X/S", "Xbox One", "PS5", "Xbox Cloud Gaming", "Steam Deck"],
    minSpecs: "Intel Core i5-4460 / AMD Ryzen 3 1200 / 8GB RAM / GTX 970 / RX 470 / 110GB",
    recommendedSpecs: "Intel Core i5-8400 / AMD Ryzen 5 1500X / 16GB RAM / GTX 1070 / RX 590 / 110GB SSD",
    req: { min: { cpu: 4.5, gpu: 4.5, ram: 8 }, rec: { cpu: 6, gpu: 4.5, ram: 16 } },
    compatibilityVerdict: "Very well optimised: runs on older gaming PCs",
    recommendedGear: "Racing Wheel or Xbox Controller",
    categorySlug: "microsoft-xbox",
    status: "Released November 2021",
    coverImage: "/images/trending_forza.jpg",
    lowEndAlternatives: "Xbox Cloud Gaming streams it to phones, tablets and older PCs."
  },
  {
    id: "game-marvel-rivals",
    gameTitle: "Marvel Rivals",
    era: "modern",
    eraLabel: "Released 2024",
    genre: "Free-to-Play Hero Shooter",
    platforms: ["PC (Steam/Epic)", "PS5", "Xbox Series X/S"],
    minSpecs: "Intel Core i5-6600K / AMD Ryzen 5 1600X / 16GB RAM / GTX 1060 6GB / RX 580 / 70GB",
    recommendedSpecs: "Intel Core i5-10400 / AMD Ryzen 5 5600X / 16GB RAM / RTX 2060 Super / RX 5700 XT / 70GB SSD",
    req: { min: { cpu: 4.5, gpu: 4.5, ram: 16 }, rec: { cpu: 7, gpu: 6, ram: 16 } },
    compatibilityVerdict: "Free to play; runs on mid-range PCs",
    recommendedGear: "Lightweight Mouse + 144Hz Monitor",
    categorySlug: "pc-handheld-pc",
    status: "Released December 2024",
    coverImage: "/images/trending_esports.jpg",
    lowEndAlternatives: "Use the lowest preset with upscaling (FSR / XeSS) on older graphics cards."
  },
  {
    id: "game-monster-hunter-wilds",
    gameTitle: "Monster Hunter Wilds",
    era: "modern",
    eraLabel: "Released 2025",
    genre: "Action RPG",
    platforms: ["PC (Steam)", "PS5", "Xbox Series X/S"],
    minSpecs: "Intel Core i5-10400 / AMD Ryzen 5 3600 / 16GB RAM / GTX 1660 Super / RX 5500 XT / 75GB SSD",
    recommendedSpecs: "Intel Core i5-11600K / AMD Ryzen 5 3600X / 16GB RAM / RTX 2070 Super / RTX 4060 / RX 6700 XT / 75GB SSD",
    req: { min: { cpu: 7, gpu: 4.5, ram: 16 }, rec: { cpu: 7, gpu: 7, ram: 16 } },
    compatibilityVerdict: "Demanding on CPU and GPU; SSD required",
    recommendedGear: "Controller + 1440p Monitor",
    categorySlug: "pc-handheld-pc",
    status: "Released February 2025",
    coverImage: "/images/trending_elden.jpg",
    lowEndAlternatives: "Use the Lowest preset with upscaling; PS5 or Xbox Series X is the simpler option."
  },
  {
    id: "game-ghost-of-tsushima",
    gameTitle: "Ghost of Tsushima Director's Cut",
    era: "modern",
    eraLabel: "PC release 2024",
    genre: "Open World Action Adventure",
    platforms: ["PC (Steam/Epic)", "PS5", "PS4", "Steam Deck (Verified)"],
    minSpecs: "Intel Core i3-7100 / AMD Ryzen 3 1200 / 8GB RAM / GTX 960 4GB / RX 5500 XT / 75GB SSD",
    recommendedSpecs: "Intel Core i5-8600 / AMD Ryzen 5 3600 / 16GB RAM / RTX 2060 / RX 5600 XT / 75GB SSD",
    req: { min: { cpu: 4.5, gpu: 4.5, ram: 8 }, rec: { cpu: 6, gpu: 6, ram: 16 } },
    compatibilityVerdict: "Well optimised: runs on older gaming PCs and Steam Deck",
    recommendedGear: "DualSense Controller (supported on PC)",
    categorySlug: "sony-playstation",
    status: "PC release May 2024",
    coverImage: "/images/handheld_console.jpg",
    lowEndAlternatives: "It also runs on Steam Deck."
  },
  {
    id: "game-indiana-jones",
    gameTitle: "Indiana Jones and the Great Circle",
    era: "modern",
    eraLabel: "Released 2024",
    genre: "Action Adventure",
    platforms: ["PC (Steam / Xbox App)", "Xbox Series X/S", "PS5", "Xbox Cloud Gaming"],
    minSpecs: "Intel Core i7-10700K / AMD Ryzen 7 3700X / 16GB RAM / RTX 2060 Super 8GB / RX 6600 8GB / 120GB SSD",
    recommendedSpecs: "Intel Core i7-12700K / AMD Ryzen 7 7700 / 32GB RAM / RTX 3080 Ti / RX 7700 XT / 120GB SSD",
    req: { min: { cpu: 7, gpu: 6, ram: 16 }, rec: { cpu: 8.5, gpu: 8.5, ram: 32 } },
    compatibilityVerdict: "Requires a ray-tracing graphics card with 8GB+ VRAM",
    recommendedGear: "Controller + OLED TV or Monitor",
    categorySlug: "microsoft-xbox",
    status: "Released December 2024",
    coverImage: "/images/review_chair.jpg",
    lowEndAlternatives: "Xbox Cloud Gaming (Game Pass Ultimate) streams it without a ray-tracing graphics card."
  },
  {
    id: "game-ea-fc-25",
    gameTitle: "EA Sports FC 25",
    era: "modern",
    eraLabel: "Released 2024",
    genre: "Football / Sports",
    platforms: ["PC (Steam / EA App)", "PS5", "PS4", "Xbox Series X/S", "Xbox One", "Nintendo Switch"],
    minSpecs: "Intel Core i5-6600K / AMD Ryzen 5 1600 / 8GB RAM / GTX 1050 Ti / RX 570 / 100GB",
    recommendedSpecs: "Intel Core i7-6700 / AMD Ryzen 7 2700X / 12GB RAM / GTX 1660 / RX 5600 XT / 100GB",
    req: { min: { cpu: 4.5, gpu: 4.5, ram: 8 }, rec: { cpu: 6, gpu: 4.5, ram: 12 } },
    compatibilityVerdict: "Runs on most gaming PCs and every current console",
    recommendedGear: "Controller (PlayStation or Xbox)",
    categorySlug: "sony-playstation",
    status: "Released September 2024",
    coverImage: "/images/trending_esports.jpg",
    lowEndAlternatives: "Play the console version, or lower the resolution on entry graphics cards."
  },

  // 3. RED DEAD REDEMPTION 2 (RDR2)
  {
    id: "game-rdr2",
    gameTitle: "Red Dead Redemption 2 & Online",
    era: "modern",
    eraLabel: "Masterpiece",
    genre: "Open World Western RPG",
    platforms: [
      "PC Desktop / Laptop", 
      "PS5 (via Backwards Backwards Compatibility Mode)", 
      "PS4 / PS4 Pro", 
      "Xbox Series X/S", 
      "Xbox One / One X", 
      "Steam Deck OLED (Verified Handheld Preset)", 
      "ROG Ally X (FSR Resolution Scaling)"
    ],
    minSpecs: "Core i5-2500K / 8GB RAM / GTX 770 2GB / 150GB Storage",
    recommendedSpecs: "Ryzen 5 5600X / 16GB RAM / RTX 3070 8GB / Fast NVMe SSD",
    req: { min: { cpu: 4.5, gpu: 4.5, ram: 8 }, rec: { cpu: 7, gpu: 6, ram: 12 } },
    compatibilityVerdict: "Runs on all modern PC and 8th/9th Gen Consoles",
    recommendedGear: "Apex Pro Wireless Gamepad + HyperX Cloud III Headset",
    categorySlug: "pc-handheld-pc",
    status: "Verified Flawless",
    coverImage: "/images/gaming_monitor.jpg",
    lowEndAlternatives: "Red Dead Redemption 1 Remaster on Switch, PS4, or PC (runs on budget laptops)."
  },

  // 4. CALL OF DUTY: BLACK OPS 6
  {
    id: "game-mod-1",
    gameTitle: "Call of Duty: Black Ops 6 & Warzone",
    era: "modern",
    eraLabel: "Modern Hit 2024",
    genre: "Fast-Paced First-Person Shooter",
    platforms: [
      "PC Desktop (DirectX 12)", 
      "Gaming Laptop", 
      "PS5", 
      "PS4", 
      "Xbox Series X/S", 
      "Xbox One", 
      "Xbox Cloud Gaming", 
      "GeForce NOW (High Refresh Rate Cloud Streaming)"
    ],
    minSpecs: "Core i5-6600 / 8GB RAM / GTX 960 or GTX 1650 / 128GB SSD",
    recommendedSpecs: "Ryzen 5 7600X / 16GB RAM / RTX 4070 / 240Hz OLED",
    req: { min: { cpu: 4.5, gpu: 4.5, ram: 8 }, rec: { cpu: 7, gpu: 6, ram: 16 } },
    compatibilityVerdict: "Cross-Play across PC, PlayStation, Xbox, and GeForce NOW Cloud",
    recommendedGear: "Logitech G Pro X TKL + Razer DeathAdder V3 Pro 8000Hz",
    categorySlug: "pc-handheld-pc",
    status: "Fully Verified",
    coverImage: "/images/hero_cod.jpg",
    lowEndAlternatives: "Use Xbox Cloud Gaming / GeForce NOW to stream without downloading 150GB, or play Warzone Mobile APK on Android/iOS."
  },

  // 5. CYBERPUNK 2077: PHANTOM LIBERTY
  {
    id: "game-mod-3",
    gameTitle: "Cyberpunk 2077: Phantom Liberty",
    era: "modern",
    eraLabel: "Visual Benchmark",
    genre: "Sci-Fi Cyberpunk RPG",
    platforms: [
      "PC Desktop (Full Path Tracing)", 
      "Gaming Laptop (DLSS 3.5)", 
      "PS5 (Performance Mode / Ray Tracing Mode)", 
      "Xbox Series X", 
      "Xbox Series S (Dynamic Resolution Mode)", 
      "GeForce NOW (Ultimate Cloud Performance Mode)", 
      "Steam Deck (Optimized Handheld Preset)"
    ],
    minSpecs: "Core i7-6700 / 12GB RAM / GTX 1060 6GB / 70GB SSD (SSD Required)",
    recommendedSpecs: "Core i7-14700K / 32GB RAM / RTX 4080 / Gen4 SSD",
    req: { min: { cpu: 4.5, gpu: 4.5, ram: 12 }, rec: { cpu: 8.5, gpu: 6, ram: 16 } },
    compatibilityVerdict: "Available on PC, PS5, Xbox Series & GeForce NOW",
    recommendedGear: "custom-rtx4090-desktop RTX 4090 Battlestation Rig + 4K OLED Monitor",
    categorySlug: "pc-handheld-pc",
    status: "Fully Verified",
    coverImage: "/images/streaming_vr_gear.jpg",
    lowEndAlternatives: "Stream over NVIDIA GeForce NOW at max settings on any old laptop or phone."
  },

  // 6. ELDEN RING & SHADOW OF THE ERDTREE
  {
    id: "game-mod-2",
    gameTitle: "Elden Ring: Shadow of the Erdtree",
    era: "modern",
    eraLabel: "GOTY Masterpiece",
    genre: "Dark Fantasy Action RPG Souls-like",
    platforms: [
      "PC Desktop", 
      "Gaming Laptop", 
      "PS5", 
      "PS4 / PS4 Pro", 
      "Xbox Series X/S", 
      "Xbox One", 
      "Steam Deck (Verified Handheld Performance)", 
      "ROG Ally / Legion Go (Smooth Handheld Performance)"
    ],
    minSpecs: "Core i5-8400 / 12GB RAM / GTX 1060 3GB / 60GB Storage",
    recommendedSpecs: "Core i7-12700K / 16GB RAM / RTX 3070 8GB / SSD",
    req: { min: { cpu: 6, gpu: 4.5, ram: 12 }, rec: { cpu: 7, gpu: 4.5, ram: 16 } },
    compatibilityVerdict: "Flawless support across PC, PlayStation, Xbox, and Handhelds",
    recommendedGear: "Apex Pro Wireless Controller + ROG 360Hz OLED Monitor",
    categorySlug: "sony-playstation",
    status: "Fully Verified",
    coverImage: "/images/trending_elden.jpg",
    lowEndAlternatives: "Dark Souls 1 Remastered or Dark Souls 2: Scholar of the First Sin (runs on most older PCs)."
  },

  // 7. MINECRAFT (Java & Bedrock Edition)
  {
    id: "game-minecraft",
    gameTitle: "Minecraft (Java & Bedrock)",
    era: "modern",
    eraLabel: "Universal Classic",
    genre: "Sandbox Survival & Building",
    platforms: [
      "PC (Windows/Mac/Linux)", 
      "PS5 / PS4 / PS3 / PS Vita", 
      "Xbox Series / One / 360", 
      "Nintendo Switch / Wii U / 3DS", 
      "Android & iOS (Bedrock Mobile)", 
      "Raspberry Pi", 
      "Chromebook", 
      "Steam Deck (Java via Prism Launcher)"
    ],
    minSpecs: "Intel Core i3-10100 or Ryzen 3 3100 / 8GB RAM (12GB with integrated graphics) / GTX 950, RX 460 or Arc A310",
    recommendedSpecs: "Intel Core i5-12400 or Ryzen 5 5600 / 16GB RAM / RTX 2060, RX 5600 XT or Arc A580",
    req: { min: { cpu: 5, gpu: 1.8, ram: 8 }, rec: { cpu: 7, gpu: 6, ram: 16 } },
    compatibilityVerdict: "Runs on literally every gaming platform in existence",
    recommendedGear: "Logitech G Pro X Keyboard + Razer DeathAdder V3 Pro",
    categorySlug: "pc-handheld-pc",
    status: "Universal Compatibility",
    coverImage: "/images/gaming_laptop.jpg",
    lowEndAlternatives: "Use Sodium + Lithium optimization mods on Java, or play Minecraft Bedrock / Minetest on budget phones."
  },

  // 8. VALORANT & COUNTER-STRIKE 2
  {
    id: "game-mod-4",
    gameTitle: "Valorant & Counter-Strike 2",
    era: "modern",
    eraLabel: "Tactical Esports",
    genre: "Competitive First-Person Shooter",
    platforms: [
      "PC Desktop (Vanguard / VAC)", 
      "Gaming Laptop", 
      "PS5 (Valorant Console)", 
      "Xbox Series X/S (Valorant Console)"
    ],
    minSpecs: "Intel Core i3-4150 / 4GB RAM / GeForce GT 730 / 30GB Storage",
    recommendedSpecs: "Ryzen 7 7800X3D / 32GB RAM / RTX 4070 Ti / 360Hz Monitor",
    req: { min: { cpu: 4.5, gpu: 1.8, ram: 8 }, rec: { cpu: 7, gpu: 4.5, ram: 16 } },
    compatibilityVerdict: "Both run on PC; Valorant is also on PS5 and Xbox Series",
    recommendedGear: "ROG Swift 360Hz QD-OLED + PTFE Mouse Skates",
    categorySlug: "pc-handheld-pc",
    status: "Fully Verified",
    coverImage: "/images/battlestation_pc.jpg",
    lowEndAlternatives: "CS 1.6 or CS:Source (runs smoothly on lightweight PCs and laptops)."
  },

  // 9. FORTNITE CHAPTER 5 & UNREAL ENGINE 5.4
  {
    id: "game-mod-8",
    gameTitle: "Fortnite & Unreal Editor for Fortnite (UEFN)",
    era: "modern",
    eraLabel: "Battle Royale & Creative",
    genre: "Battle Royale & Sandbox",
    platforms: [
      "PC Desktop / Laptop", 
      "PS5 / PS4", 
      "Xbox Series X/S / Xbox One", 
      "Nintendo Switch (30Hz Mode)", 
      "Android APK (Direct from Epic Games)", 
      "iOS (EU Epic Store & Cloud)", 
      "Xbox Cloud Gaming & GeForce NOW (Free to Play)"
    ],
    minSpecs: "Core i3-3225 / 8GB RAM / Intel HD 4000 / 30GB Storage",
    recommendedSpecs: "Core i5-12400 / 16GB RAM / RTX 3060 / NVMe SSD",
    req: { min: { cpu: 4.5, gpu: 1.8, ram: 8 }, rec: { cpu: 6, gpu: 4.5, ram: 16 } },
    compatibilityVerdict: "Playable on all consoles, PC, Android, and Cloud for Free",
    recommendedGear: "Razer DeathAdder V3 Pro + Coiled USB-C Cable",
    categorySlug: "pc-handheld-pc",
    status: "Fully Verified",
    coverImage: "/images/trending_esports.jpg",
    lowEndAlternatives: "Switch to 'Performance Mode' in PC settings for smooth performance on entry-level laptops, or stream free on Xbox Cloud."
  },

  // 10. MARVEL'S SPIDER-MAN 2
  {
    id: "game-mod-5",
    gameTitle: "Marvel's Spider-Man 2",
    era: "modern",
    eraLabel: "PlayStation Exclusive / PC Upcoming",
    genre: "Superhero Cinematic Action",
    platforms: [
      "PS5 (Performance Ray Tracing / High Refresh Rate Fidelity)", 
      "PS5 Pro (PSSR High-Ray Tracing Output)", 
      "PC (Expected 2025 Port)"
    ],
    minSpecs: "PlayStation 5 Console Hardware / Ultra High-Speed HDMI 2.1 Cable",
    recommendedSpecs: "PS5 Pro + 4K 120Hz OLED TV / DualSense Edge",
    req: { min: { cpu: 4.5, gpu: 4.5, ram: 16 }, rec: { cpu: 7, gpu: 7, ram: 16 } },
    compatibilityVerdict: "PS5 and PS5 Pro Exclusive",
    recommendedGear: "DualSense Edge + 8K Ultra High Speed HDMI 2.1 Cable",
    categorySlug: "sony-playstation",
    status: "Fully Verified",
    coverImage: "/images/trending_spiderman.jpg",
    lowEndAlternatives: "Marvel's Spider-Man Remastered & Miles Morales on PC (playable on GTX 1060 or Steam Deck)."
  },

  // 11. GENSHIN IMPACT & HONKAI: STAR RAIL
  {
    id: "game-genshin",
    gameTitle: "Genshin Impact & Honkai: Star Rail",
    era: "modern",
    eraLabel: "Anime Action RPG",
    genre: "Open World Gacha RPG",
    platforms: [
      "PC Desktop / Laptop", 
      "PS5 (4K Enhanced Resolution Mode)", 
      "PS4", 
      "Android Phones & Tablets (Google Play / APK)", 
      "iPhone & iPad (High Refresh Rate Output)", 
      "GeForce NOW Cloud"
    ],
    minSpecs: "Core i5 / 8GB RAM / GT 1030 2GB / 100GB Storage (PC) | Snapdragon 660 (Mobile)",
    recommendedSpecs: "Core i7 / 16GB RAM / RTX 3060 / SSD | Snapdragon 8 Gen 2/3 / A17 Pro",
    req: { min: { cpu: 4.5, gpu: 1.8, ram: 8 }, rec: { cpu: 7, gpu: 4.5, ram: 16 } },
    compatibilityVerdict: "Cross-Save & Cross-Play between PC, Mobile, and PlayStation",
    recommendedGear: "Backbone One Mobile Controller + HyperX Cloud III Wireless",
    categorySlug: "mobile",
    status: "Fully Verified",
    coverImage: "/images/handheld_console.jpg",
    lowEndAlternatives: "Stream directly via GeForce NOW Cloud on any potato laptop or browser without installing 100GB."
  },

  // 12. THE LEGEND OF ZELDA: TEARS OF THE KINGDOM
  {
    id: "game-zelda",
    gameTitle: "The Legend of Zelda: Tears of the Kingdom",
    era: "modern",
    eraLabel: "Nintendo Masterpiece",
    genre: "Open World Physics Adventure",
    platforms: [
      "Nintendo Switch OLED", 
      "Nintendo Switch (Standard/Lite)", 
      "Nintendo Switch 2 (Backwards Compatible Enhanced Mode)", 
      "PC Handhelds / PC via Emulators (High-Resolution Emulation Mode)"
    ],
    minSpecs: "Nintendo Switch Hardware | PC: Core i5-11400 / 16GB RAM / RTX 2060",
    recommendedSpecs: "Switch OLED + Pro Controller | PC: Core i7-13700K / 32GB RAM / RTX 4070",
    compatibilityVerdict: "Native to Nintendo Switch; Smooth Output on High-Performance PC Rigs",
    recommendedGear: "Nintendo Switch Pro Controller + SanDisk 512GB MicroSDXC",
    categorySlug: "nintendo-home",
    status: "Fully Verified",
    coverImage: "/images/handheld_console.jpg",
    lowEndAlternatives: "Zelda: Breath of the Wild (Wii U / Switch) or classic Zelda games on Game Boy Advance / N64 emulators."
  },

  // 13. GRAND THEFT AUTO: SAN ANDREAS (ORIGINAL & DEFINITIVE)
  {
    id: "game-clas-2",
    gameTitle: "Grand Theft Auto: San Andreas (Original, SAMP & Definitive)",
    era: "classic",
    eraLabel: "Classic Legend",
    genre: "Open World Classic Action",
    platforms: [
      "PC Desktop / Laptop (Original 2004 + SAMP Multiplayer)", 
      "PS5 / PS4 / PS3 / PS2 (Original Disc)", 
      "Xbox Series / Xbox One / Original Xbox (2001)", 
      "Nintendo Switch (Definitive Edition)", 
      "Handhelds (PSP via GTA Stories, Handheld Compatibility, PS Vita)", 
      "Android & iOS (Netflix GTA Trilogy & APK)", 
      "China Handhelds (Anbernic RG35XX, Miyoo Mini via PortMaster)"
    ],
    minSpecs: "Core 2 Duo / 1GB VRAM / 2GB RAM / 4GB Storage",
    recommendedSpecs: "Any Modern PC, Laptop, or Smartphone",
    compatibilityVerdict: "Runs on a wide range of PC hardware",
    recommendedGear: "Apex Pro Wireless Gamepad + Fast Charging Dock",
    categorySlug: "pc-handheld-pc",
    status: "Broad System Compatibility",
    coverImage: "/images/gaming_laptop.jpg",
    lowEndAlternatives: "Plays smoothly on literally every $30 office PC, old Android phone, or retro handheld (Miyoo/Anbernic)."
  },

  // 14. COUNTER-STRIKE 1.6 & SOURCE
  {
    id: "game-clas-1",
    gameTitle: "Counter-Strike 1.6 & CS: Source",
    era: "classic",
    eraLabel: "Immortal Esports",
    genre: "Classic First-Person Shooter",
    platforms: [
      "PC Desktop (Windows XP/7/10/11)", 
      "Gaming Laptop & Budget Office Laptops", 
      "Handhelds (Steam Deck Compatibility)", 
      "Raspberry Pi 4/5", 
      "Android (via Xash3D CS 1.6 APK Port)"
    ],
    minSpecs: "Pentium 4 1.2GHz / 512MB RAM / 64MB Video Card / 2GB Storage",
    recommendedSpecs: "Any Dual-Core PC / 4GB RAM / 144Hz Monitor",
    compatibilityVerdict: "Broadly Compatible with Low Input Latency",
    recommendedGear: "Logitech G Pro X TKL + Pure PTFE Skates",
    categorySlug: "pc-handheld-pc",
    status: "Compatible Across Most Modern Hardware",
    coverImage: "/images/trending_esports.jpg",
    lowEndAlternatives: "Can be played directly inside web browsers or on Android with touch / gamepad via Xash3D engine."
  },

  // 15. THE ELDER SCROLLS V: SKYRIM (SPECIAL EDITION)
  {
    id: "game-clas-3",
    gameTitle: "The Elder Scrolls V: Skyrim (Special Edition & Modded)",
    era: "classic",
    eraLabel: "Legendary RPG",
    genre: "Open World Fantasy RPG",
    platforms: [
      "PC Desktop / Laptop", 
      "PS5 / PS4 / PS3", 
      "Xbox Series X/S / Xbox One / Xbox 360", 
      "Nintendo Switch (Smooth Console Port)", 
      "Handhelds (Steam Deck Verified, ROG Ally, Legion Go)"
    ],
    minSpecs: "Intel i5-750 / 8GB RAM / GTX 470 1GB / 12GB Storage",
    recommendedSpecs: "Ryzen 5 3600 / 16GB RAM / RTX 2060 6GB / SSD",
    req: { min: { cpu: 4.5, gpu: 1.8, ram: 8 }, rec: { cpu: 6, gpu: 4.5, ram: 8 } },
    compatibilityVerdict: "Runs flawlessly on PC, consoles, and handhelds",
    recommendedGear: "7-Inch OLED Gaming Handheld + Extended Desk Pad",
    categorySlug: "pc-handheld-pc",
    status: "Broad System Compatibility",
    coverImage: "/images/battlestation_pc.jpg",
    lowEndAlternatives: "Skyrim Legendary Edition (Original 2011 32-bit version) runs on budget laptops with integrated graphics."
  },

  // 16. NEED FOR SPEED: MOST WANTED (2005) & UNDERGROUND 2
  {
    id: "game-nfs-mw",
    gameTitle: "Need for Speed: Most Wanted (2005) & Underground 2",
    era: "classic",
    eraLabel: "Racing Legend",
    genre: "Arcade Street Racing",
    platforms: [
      "PC Desktop (Widescreen Patch & Remaster Mods)", 
      "PS2 (Original Disc)", 
      "Xbox 360 & Original Xbox", 
      "Nintendo GameCube", 
      "Sony PSP (Most Wanted 5-1-0)", 
      "Handhelds (Steam Deck, Retroid Pocket 4 Pro, Anbernic RG556 via PS2 Emulation)"
    ],
    minSpecs: "Pentium 4 1.4GHz / 256MB RAM / 32MB DirectX 9 GPU / 3GB Storage",
    recommendedSpecs: "Any Modern PC / Laptop with Xbox 360 Controller",
    compatibilityVerdict: "Runs on all PCs and retro handheld emulators",
    recommendedGear: "Direct-Drive Racing Wheel or Apex Pro Gamepad",
    categorySlug: "pc-handheld-pc",
    status: "Broad System Compatibility",
    coverImage: "/images/trending_forza.jpg",
    lowEndAlternatives: "PPSSPP emulator on Android / iPhone plays NFS Most Wanted 5-1-0 smoothly on supported mobile devices."
  }
];
