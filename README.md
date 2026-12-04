# Life Encyclopedia

A PHP field guide that searches iNaturalist for animals, plants, and fungi. Each species has its own title-based URL, such as `/species/mallard-6930`.

## Run locally

Use PHP 8.1 or later with the cURL and iconv extensions enabled. From the project directory, run:

```sh
php -S localhost:8000 index.php
```

Open [localhost:8000](http://localhost:8000). The included Apache rewrite rules also support the same species URLs when the project is served at the site root and `mod_rewrite` is enabled.

## Photo sources

Species records and their default photos come from iNaturalist. For automatic Unsplash photo search, create an [Unsplash developer application](https://unsplash.com/developers) and set its Access Key as the server environment variable `UNSPLASH_ACCESS_KEY` before starting PHP. Wikimedia Commons can supply images without a key.

The detail gallery uses photos for the species, supplementing its iNaturalist photos with matches from Wikimedia Commons when needed. Each displayed photo links to its credit.
