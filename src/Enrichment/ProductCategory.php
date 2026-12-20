<?php

namespace App\Enrichment;

enum ProductCategory: string
{
    case Electronics = 'electronics';
    case Computers = 'computers';
    case PhonesAccessories = 'phones_accessories';
    case HomeKitchen = 'home_kitchen';
    case Furniture = 'furniture';
    case Clothing = 'clothing';
    case Shoes = 'shoes';
    case BeautyPersonalCare = 'beauty_personal_care';
    case SportsOutdoors = 'sports_outdoors';
    case ToysGames = 'toys_games';
    case BooksMedia = 'books_media';
    case FoodBeverages = 'food_beverages';
    case OfficeSupplies = 'office_supplies';
    case Other = 'other';
}
