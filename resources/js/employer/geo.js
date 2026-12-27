/**
 * Countries and their main cities for the employer location pickers.
 *
 * Curated rather than exhaustive: Zimbabwe in full detail (the home market),
 * then the regions Zimbabwean candidates and cruise/remote employers hire in.
 * The picker always offers "Other city" so a country is never a dead end.
 */

const DATA = {
  Zimbabwe: [
    "Harare",
    "Bulawayo",
    "Chitungwiza",
    "Mutare",
    "Gweru",
    "Kwekwe",
    "Kadoma",
    "Masvingo",
    "Chinhoyi",
    "Norton",
    "Marondera",
    "Ruwa",
    "Chegutu",
    "Bindura",
    "Zvishavane",
    "Victoria Falls",
    "Hwange",
    "Beitbridge",
    "Kariba",
    "Karoi",
    "Rusape",
    "Chipinge",
    "Gwanda",
    "Plumtree",
    "Redcliff",
    "Shurugwi",
    "Lupane",
    "Nyanga",
  ],
  "South Africa": [
    "Johannesburg",
    "Cape Town",
    "Durban",
    "Pretoria",
    "Port Elizabeth (Gqeberha)",
    "Bloemfontein",
    "East London",
    "Polokwane",
    "Nelspruit (Mbombela)",
    "Sandton",
    "Stellenbosch",
    "Musina",
  ],
  Botswana: ["Gaborone", "Francistown", "Maun", "Kasane", "Selebi-Phikwe", "Palapye", "Lobatse"],
  Zambia: ["Lusaka", "Ndola", "Kitwe", "Livingstone", "Kabwe", "Chingola", "Solwezi"],
  Mozambique: ["Maputo", "Beira", "Nampula", "Tete", "Chimoio", "Matola"],
  Namibia: ["Windhoek", "Walvis Bay", "Swakopmund", "Oshakati", "Rundu"],
  Malawi: ["Lilongwe", "Blantyre", "Mzuzu", "Zomba"],
  Tanzania: ["Dar es Salaam", "Dodoma", "Arusha", "Mwanza", "Zanzibar City"],
  Kenya: ["Nairobi", "Mombasa", "Kisumu", "Nakuru", "Eldoret"],
  Uganda: ["Kampala", "Entebbe", "Jinja", "Gulu"],
  Rwanda: ["Kigali", "Butare", "Gisenyi"],
  Ethiopia: ["Addis Ababa", "Dire Dawa", "Mekelle"],
  Ghana: ["Accra", "Kumasi", "Tamale", "Takoradi"],
  Nigeria: ["Lagos", "Abuja", "Port Harcourt", "Kano", "Ibadan"],
  Egypt: ["Cairo", "Alexandria", "Giza", "Sharm El Sheikh"],
  Morocco: ["Casablanca", "Rabat", "Marrakech", "Tangier"],
  Mauritius: ["Port Louis", "Curepipe", "Grand Baie"],
  Seychelles: ["Victoria"],
  Angola: ["Luanda", "Benguela", "Huambo"],
  "DR Congo": ["Kinshasa", "Lubumbashi", "Goma"],
  "United Kingdom": [
    "London",
    "Manchester",
    "Birmingham",
    "Leeds",
    "Glasgow",
    "Liverpool",
    "Bristol",
    "Edinburgh",
    "Southampton",
  ],
  Ireland: ["Dublin", "Cork", "Galway"],
  "United States": [
    "New York",
    "Miami",
    "Fort Lauderdale",
    "Los Angeles",
    "Chicago",
    "Houston",
    "Atlanta",
    "San Francisco",
    "Seattle",
    "Washington DC",
    "Orlando",
  ],
  Canada: ["Toronto", "Vancouver", "Montreal", "Calgary", "Ottawa"],
  Australia: ["Sydney", "Melbourne", "Brisbane", "Perth", "Adelaide"],
  "New Zealand": ["Auckland", "Wellington", "Christchurch"],
  "United Arab Emirates": ["Dubai", "Abu Dhabi", "Sharjah", "Ras Al Khaimah"],
  "Saudi Arabia": ["Riyadh", "Jeddah", "Dammam"],
  Qatar: ["Doha"],
  Kuwait: ["Kuwait City"],
  Oman: ["Muscat"],
  Bahrain: ["Manama"],
  India: ["Mumbai", "Delhi", "Bengaluru", "Chennai", "Hyderabad", "Kolkata"],
  China: ["Shanghai", "Beijing", "Shenzhen", "Guangzhou", "Hong Kong"],
  Singapore: ["Singapore"],
  Malaysia: ["Kuala Lumpur", "Penang"],
  Philippines: ["Manila", "Cebu"],
  Indonesia: ["Jakarta", "Bali"],
  Japan: ["Tokyo", "Osaka"],
  Germany: ["Berlin", "Munich", "Frankfurt", "Hamburg"],
  France: ["Paris", "Marseille", "Lyon"],
  Netherlands: ["Amsterdam", "Rotterdam", "The Hague"],
  Spain: ["Madrid", "Barcelona", "Palma de Mallorca"],
  Italy: ["Rome", "Milan", "Genoa", "Naples", "Venice"],
  Portugal: ["Lisbon", "Porto"],
  Greece: ["Athens", "Piraeus"],
  Switzerland: ["Zurich", "Geneva"],
  Norway: ["Oslo", "Bergen"],
  Sweden: ["Stockholm", "Gothenburg"],
  Denmark: ["Copenhagen"],
  Turkey: ["Istanbul", "Ankara", "Izmir"],
  Brazil: ["Sao Paulo", "Rio de Janeiro"],
  Mexico: ["Mexico City", "Cozumel"],
  Bahamas: ["Nassau"],
  Barbados: ["Bridgetown"],
};

const ZW = "Zimbabwe";

/** Zimbabwe first (home market), then the rest alphabetically. */
export const COUNTRIES = [
  ZW,
  ...Object.keys(DATA)
    .filter((c) => c !== ZW)
    .sort((a, b) => a.localeCompare(b)),
];

export function citiesOf(country) {
  return DATA[country] ?? [];
}

/** Marker value of the city dropdown that reveals a free-text city field. */
export const OTHER_CITY = "__other__";

/**
 * Split a stored "city" back into the picker's two controls: a known city for
 * the country, or "other" plus its free text.
 */
export function splitCity(country, city) {
  if (!city) return { city: "", custom: "" };
  return citiesOf(country).includes(city)
    ? { city, custom: "" }
    : { city: OTHER_CITY, custom: city };
}
