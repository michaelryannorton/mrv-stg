// All the words and pictures of the Activities and Geocaching pages, apart from their layout. Edit them here.
//
// - Change the words between the backticks (`like this`). Quotes and apostrophes are fine inside them.
// - DRAFT shows a line at the top of both pages saying the words are placeholders. Set it to false when they are not.
// - A picture with no `src` shows as a labelled box. To add one, put the file in public/images/recreation/ and give
//   `src` (starting with /images/recreation/), `alt` (what is in it) and `credit` (who made it and its license).
// - Rebuild (npm run build) and deploy for a change to appear on a server.
//
// Pictures: only Michael's own, public domain, CC0, CC BY or CC BY-SA. The one exception is the map screenshot
// (decisions/2026-11-30-geocaching-map-screenshot.md in the project folder).

export const DRAFT = true;

export const DRAFT_NOTE = `Draft: the words and pictures on this page are placeholders.`;

export interface Picture {
    /** What picture belongs here, shown in the box until there is one. */
    wanted: string;
    /** Smaller copies of a library picture. */
    srcSet?: string;
    src?: string;
    alt?: string;
    /** Credit line shown under the picture. */
    credit?: string;
    creditLink?: { label: string; href: string };
    width?: number;
    height?: number;
}

export interface Activity {
    id: string;
    title: string;
    type: string;
    summary: string;
    /** The Ziggy route of its page. An activity without one shows as coming soon and is not a link. */
    route?: string;
    /** Choices added to the address of its page (the Outdoors list narrowed to one activity). */
    query?: Record<string, string>;
    cost?: string;
    season?: string;
    where?: string;
    /** True for something that is not happening now but stays listed. Its card says so. */
    paused?: boolean;
    /** Places outside the site to follow it, shown on a card that has no page of its own. */
    links?: { label: string; href: string }[];
    picture: Picture;
}

export const ACTIVITIES_PAGE = {
    description: `Things to do outdoors around the Mojave River Valley.`,
    eyebrow: `Recreation`,
    title: `Things to do out here`,
    intro: `Ways to get outside around Victorville, Apple Valley, Hesperia and the rest of the valley. We are starting with one and adding more as we write them up.`,
    heading: `Activities`,
    soon: `Coming soon`,
};

export const ACTIVITIES: Activity[] = [
    {
        id: 'geocaching',
        title: `Geocaching`,
        type: `Outdoor treasure hunt`,
        summary: `Use your phone to find containers that other people have hidden, from city sidewalks to open desert.`,
        route: 'activities.geocaching',
        cost: `Free to start`,
        season: `Fall to spring`,
        where: `Across the valley`,
        picture: { wanted: `Someone searching among desert rocks or Joshua trees` },
    },
    {
        id: 'museums',
        title: `Museums`,
        type: `History, nature and art indoors`,
        summary: `Local history, railroads, aviation, desert nature and art, with when and how to visit each place.`,
        route: 'museums.index',
        cost: `Many are free`,
        season: `Year round, some seasonal`,
        where: `Across the valley and nearby towns`,
        picture: { wanted: `The front of a local museum` },
    },
    {
        id: 'dv8-artwalk',
        title: `DV8 Artwalk`,
        type: `Monthly art walk`,
        summary: `An art walk held every third Friday at the Santa Fe Trading Co. in Victorville. It is not meeting right now. Its Instagram account is the place to watch for news.`,
        where: `Santa Fe Trading Co., 15464 7th St, Victorville`,
        paused: true,
        links: [{ label: `@dv8artwalk on Instagram`, href: 'https://www.instagram.com/dv8artwalk/' }],
        picture: { wanted: `An art walk evening, or the Santa Fe Trading Co. storefront` },
    },
    {
        id: 'outdoors',
        title: `Parks, trails and outdoor programs`,
        type: `Places to go outside`,
        summary: `Parks, trails, lakes, campgrounds, courses and volunteer days in the valley and the mountains and desert around it, with what we could and could not confirm.`,
        route: 'outdoors.index',
        cost: `Many are free`,
        season: `Year round, some seasonal`,
        where: `The valley and the mountains and desert around it`,
        picture: { wanted: `A park or trail in the valley` },
    },
    {
        id: 'hiking',
        title: `Hiking`,
        type: `On foot`,
        summary: `Trails, washes and ridge walks within a short drive, from the Mojave Narrows to the San Bernardino Mountains.`,
        route: 'outdoors.index',
        query: { activity: 'Hike' },
        where: `The valley and the mountains and desert around it`,
        picture: { wanted: `A trail in the region` },
    },
    {
        id: 'stargazing',
        title: `Stargazing`,
        type: `Night sky`,
        summary: `Where to go when you want a darker sky than your back yard.`,
        route: 'outdoors.index',
        query: { activity: 'Stargazing' },
        picture: { wanted: `The night sky over the desert` },
    },
    {
        id: 'rockhounding',
        title: `Rockhounding`,
        type: `Rocks and minerals`,
        summary: `What the desert floor holds, and where collecting is allowed.`,
        route: 'outdoors.index',
        query: { activity: 'Rockhounding' },
        picture: { wanted: `A hand holding a desert rock or mineral` },
    },
];

/** The label on the card of an activity that is listed but not happening now. */
export const ACTIVITY_PAUSED = `Not meeting right now`;

export const GEOCACHING_LINK = 'https://www.geocaching.com/play';

export const GEOCACHING_PAGE = {
    description: `What geocaching is, how to start, and what to know before looking for caches in the Mojave River Valley.`,
    eyebrow: `Recreation · Geocaching`,
    title: `A treasure hunt hiding all around you`,
    intro: `There are small containers tucked away across the valley, and most people walk right past them. Geocaching is the game of going out to find them.`,
    button: `Start at geocaching.com`,
    heroPicture: { wanted: `Someone searching among desert rocks or Joshua trees` } as Picture,

    what: {
        heading: `What is geocaching?`,
        paragraphs: [
            `One person hides a container, notes its map position and publishes it. Other people use a phone or GPS unit to get close, and then rely on their eyes and wits for the rest.`,
            `A cache might be as small as your fingertip or as large as a lunch box. Inside there is a logbook to sign, and sometimes small trinkets to trade.`,
            `It works for a quick stop between errands or for a whole day out. Families, solo walkers and clubs all play.`,
        ],
    },

    how: {
        heading: `How it works`,
        steps: [
            {
                title: `Make a free account`,
                text: `Sign up at geocaching.com or in the official app. Paid membership adds features, but you can start without it.`,
            },
            {
                title: `Pick a cache`,
                text: `Look at the map and choose one nearby. Check how hard it is, how rough the ground is and what recent finders wrote.`,
            },
            { title: `Go to the spot`, text: `Follow your phone until you are close. The last few steps are a search.` },
            { title: `Sign the log`, text: `Bring a pen. Write your name and the date. If you take a trinket, leave one worth at least as much.` },
            { title: `Put it back`, text: `Close it up and hide it just as you found it, so the next person gets the same hunt.` },
            { title: `Record your find`, text: `Log it online. The person who hid it will be glad to hear from you.` },
        ],
        picture: { wanted: `An opened cache with its logbook` } as Picture,
    },

    types: {
        heading: `Kinds of caches`,
        intro: `A few you are likely to meet.`,
        items: [
            { title: `Traditional`, text: `The simplest kind: a container with a log, at the posted position.` },
            { title: `Multi-cache`, text: `A trail of two or more stops. The posted position is the first, and each stop points to the next.` },
            { title: `Mystery`, text: `Also called a puzzle cache. Solve something first to learn where the container really is.` },
            {
                title: `EarthCache`,
                text: `No container. You visit a feature of the landscape, learn about it and answer questions from what you see.`,
            },
            { title: `Event`, text: `A meet-up of players. Some are Cache In Trash Out days, spent cleaning up the places we play.` },
        ],
    },

    valley: {
        heading: `Around the valley`,
        paragraphs: [
            `Victorville, Apple Valley and Hesperia are thick with caches. Some sit near shops and parks, others out along dirt roads and washes, and a few are laid out so that they draw shapes on the map.`,
            `The picture shows how they were spread when it was taken. Caches come and go, so check the live map before you head out.`,
        ],
        picture: {
            wanted: `Map of caches around the valley`,
            src: '/images/recreation/geocaching-map-victor-valley.webp',
            alt: `Map of Victorville, Apple Valley and Hesperia on geocaching.com, covered in geocache markers`,
            credit: `Screenshot of the geocaching.com map, November 2026. © Groundspeak, Inc. Base map © MapTiler © OpenStreetMap contributors.`,
            creditLink: { label: `See the live map at geocaching.com`, href: GEOCACHING_LINK },
            width: 2000,
            height: 1131,
        } as Picture,
    },

    desert: {
        heading: `Before you go out in the desert`,
        points: [
            { title: `Heat`, text: `Summer afternoons can be dangerous. Go in the cool months or early in the morning.` },
            { title: `Water`, text: `Carry more than you think you need, even for a short walk.` },
            { title: `Tell someone`, text: `Say where you are going and when you will be back. Phone coverage is patchy in places.` },
            { title: `Hands and feet`, text: `Rattlesnakes and scorpions like the same cool hiding places. Look before you reach.` },
            { title: `Old mines`, text: `Stay out of shafts and tunnels and keep well back from their edges.` },
            { title: `Whose land`, text: `Respect fences and posted signs. Public and private land sit side by side out here.` },
            { title: `Leave it better`, text: `Stay on existing routes, leave plants and old objects where they are, and carry out some trash.` },
        ],
        picture: { wanted: `A trail or wash in the region` } as Picture,
    },

    start: {
        heading: `Ready to look?`,
        text: `Make an account, open the map and find your nearest one.`,
        disclaimer: `Mojave River Valley is not affiliated with or endorsed by Geocaching HQ. Geocaching is a registered trademark of Groundspeak, Inc.`,
    },
};
