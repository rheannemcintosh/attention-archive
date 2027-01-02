<img src="public/favicon.svg" alt="Attention Archive icon" width="80" height="80">

# Attention Archive

Keep track of everything you watch and read.

![PHP](https://img.shields.io/badge/PHP-777BB4?style=for-the-badge&logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)
![Vue.js](https://img.shields.io/badge/Vue.js-4FC08D?style=for-the-badge&logo=vuedotjs&logoColor=white)
![Inertia.js](https://img.shields.io/badge/Inertia.js-9553E9?style=for-the-badge&logo=inertia&logoColor=white)
![TypeScript](https://img.shields.io/badge/TypeScript-3178C6?style=for-the-badge&logo=typescript&logoColor=white)
![Pest](https://img.shields.io/badge/Pest-F472B6?style=for-the-badge)
![Tailwind CSS](https://img.shields.io/badge/Tailwind%20CSS-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white)
![SQL Server](https://img.shields.io/badge/SQL%20Server-CC2927?style=for-the-badge)
![Vite](https://img.shields.io/badge/Vite-646CFF?style=for-the-badge&logo=vite&logoColor=white)
![TMDB](https://img.shields.io/badge/TMDB-01B4E4?style=for-the-badge&logo=themoviedatabase&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-2496ED?style=for-the-badge&logo=docker&logoColor=white)
![GitHub Actions](https://img.shields.io/badge/GitHub%20Actions-181717?style=for-the-badge&logo=githubactions&logoColor=white)
![Azure Container Apps](https://img.shields.io/badge/Azure%20Container%20Apps-0078D4?style=for-the-badge)
![GitHub Packages](https://img.shields.io/badge/GitHub%20Packages-181717?style=for-the-badge&logo=github&logoColor=white)
![Azure SQL](https://img.shields.io/badge/Azure%20SQL-0078D4?style=for-the-badge)
![Claude Code](https://img.shields.io/badge/Claude%20Code-D97757?style=for-the-badge)
![Dependabot](https://img.shields.io/badge/Dependabot-025E8C?style=for-the-badge&logo=dependabot&logoColor=white)

## Contents

- [Overview](#overview)
    - [The Problem](#the-problem)
    - [The Idea](#the-idea)
- [Features](#features)
    - [Find a TV Show](#find-a-tv-show)
    - [See Every Season and Episode](#see-every-season-and-episode)
    - [Mark What You've Watched](#mark-what-youve-watched)
    - [Say When, As Well As You Remember](#say-when-as-well-as-you-remember)
    - [Catch Up on Years of TV](#catch-up-on-years-of-tv)
    - [Know Where You Are With Each Show](#know-where-you-are-with-each-show)
    - [React in One Word](#react-in-one-word)
    - [Keep It to Yourself](#keep-it-to-yourself)
- [How It Works](#how-it-works)
    - [Architecture](#architecture)
    - [From Merge to Production](#from-merge-to-production)
- [Getting Started](#getting-started)
    - [Prerequisites](#prerequisites)
    - [Setup](#setup)
    - [Optional Settings](#optional-settings)
    - [Running the Tests](#running-the-tests)
- [License](#license)

## Overview

### The Problem

It is hard to remember what you have watched and read: whether you have seen something, where you left a show off, and what you thought of it. Without that, choosing what to watch or read next starts from nothing each time.

Most of that history is in the past, so the exact date is often long forgotten. If a tracker insists on one, you either guess or leave it out. Streaming services remember what you played, but only on their own service, and trackers often cover just one kind of thing. [The full problem statement](product/problem-statement.md) sets this out in detail.

Attention Archive is built first for [the Avid Archivist](product/personas.md#persona-1--the-avid-archivist), who wants a record of everything they watch and read, and later for [the Casual Chooser](product/personas.md#persona-2--the-casual-chooser), who mostly wants help deciding what to put on next.

### The Idea

The [vision](product/vision.md) is that nothing you watch or read is lost to memory, so you always know what you've finished, how you felt about it, and what to enjoy next.

It starts with a record that lets you be honest about when. A date can be a day, a month, a year or not known at all, so an old favourite is as easy to record as last night's episode.

Today that record covers TV shows. Your history is stored separately from the details of each show, so that other things you watch and read can be added later without starting again.

The [product strategy](product/strategy.md) sets the order of work. Next is finishing TV shows, with a status and a reaction for each, and then movies. After that come recommendations based on what you liked and disliked, followed by books and YouTube videos. The [idea tree](product/capabilities.md) shows everything the product could do, and is also drawn as [a diagram](product/capability_tree.svg).

## Features

### Find a TV Show

Search for a show by name. Each result has its poster, the year it first aired and a short description, so you can tell two shows with the same name apart. Add the one you want to your archive. If a show is already there, its result links to its page.

### See Every Season and Episode

Adding a show brings in all of its seasons and episodes, including any specials, with each episode's name and release date. Open an episode to read its description, or follow the link to see the show on IMDb.

Each season shows how many of its episodes you have watched, so you can see where you left off.

### Mark What You've Watched

Mark an episode as watched today in two clicks, or choose another date. If you get it wrong, change the date or unmark the episode.

### Say When, As Well As You Remember

Choose how much you know about when you watched something:

- **On a date**, such as 12 June 2019
- **In a month**, such as June 2019
- **In a year**, such as 2019
- **I don't know when**, which still records that you have seen it.

### Catch Up on Years of TV

Mark a whole season or show as watched in one go, with the same choice of dates. Episodes you have already marked keep their own dates, and episodes that aren't out yet are left alone. Specials are only included in a whole show if you ask for them.

### Know Where You Are With Each Show

Mark a show as started, finished or dropped, with the same choice of dates. Watching your first episode starts the show for you, and watching the latest one asks whether you have finished it.

**My shows** lists everything in your archive. Filter it by Watching, Finished or Dropped to find the shows you are in the middle of.

### React in One Word

Give an episode, season or show a reaction instead of a score out of ten. From worst to best, they are Painful, Passable, Pleasant, Praiseworthy and Perfect. Reacting to an episode you haven't marked as watched marks it for you, with no date.

**My reactions** lists everything you have reacted to. Filter it by one reaction to find your favourites again.

### Keep It to Yourself

Everyone has their own account, and only sees their own archive and history. You can protect your account with two-factor sign-in or a passkey.

## How It Works

### Architecture

```mermaid
flowchart TB
    Pages["Vue pages<br/>in the browser"]

    subgraph Laravel["Laravel app"]
        Auth["Fortify<br/>accounts and sign-in"]
        Controllers["Controllers<br/>validation and access"]
        Actions["Actions<br/>add a show,<br/>mark as watched"]
        Client["TMDB client"]
    end

    DB[("SQL Server<br/>users, media items<br/>and logs")]
    TMDB["TMDB<br/>show details"]

    Pages <-->|Inertia| Auth
    Pages <-->|Inertia| Controllers
    Controllers --> Actions
    Controllers --> Client
    Actions --> Client
    Client <--> TMDB
    Auth <--> DB
    Controllers <--> DB
    Actions <--> DB
```

Attention Archive is a single [Laravel](https://laravel.com/) app. Its pages are [Vue](https://vuejs.org/) components, and [Inertia.js](https://inertiajs.com/) passes data between them and Laravel's controllers, so there is no separate API. [Laravel Fortify](https://laravel.com/docs/13.x/fortify) handles accounts and sign-in.

Two [SQL Server](https://www.microsoft.com/sql-server) tables hold the archive:

- **Media items** are the shows, seasons and episodes. Each season points to its show, and each episode to its season. They are shared, so a show that two people add is only stored once.
- **Media logs** are each person's own history: which items they have watched, where they are with each show, when, and how they felt about it. A date is saved with how much of it is known, so "June 2019" is never mistaken for 1 June 2019.

Show details come from [TMDB](https://www.themoviedb.org/). The server asks for them, so the access token never reaches the browser. Adding a show saves its seasons and episodes, but an episode's description is fetched only when you open it. If TMDB can't be reached, search and adding shows stop working for a while, but everything already in your archive can still be seen and changed.

This product uses the TMDB API but is not endorsed or certified by TMDB.

### From Merge to Production

```mermaid
flowchart TB
    PR["Pull request"] -->|tests workflow| Checks["Code style, types<br/>and tests"]
    Checks --> Merge["Merge to main"]
    Merge -->|deploy workflow| Image["Production<br/>Docker image"]
    Image --> GHCR["GitHub Packages"]
    GHCR --> ACA["Azure Container Apps"]
    ACA <--> SQL[("Azure SQL")]
```

[GitHub Actions](https://github.com/features/actions) checks every pull request against a real [SQL Server](https://www.microsoft.com/sql-server) database. Merging to `main` builds the production [Docker](https://www.docker.com/) image, stores it in [GitHub Packages](https://github.com/features/packages) and updates the live app on [Azure Container Apps](https://azure.microsoft.com/products/container-apps).

The app runs any new database migrations as it starts. It scales to zero when nobody is using it, and its data is kept in a serverless [Azure SQL](https://azure.microsoft.com/products/azure-sql/database) database.

## Getting Started

The app runs in [Docker](https://www.docker.com/) through [Laravel Sail](https://laravel.com/docs/13.x/sail), which provides [PHP](https://www.php.net/), [Node.js](https://nodejs.org/), [Composer](https://getcomposer.org/) and [SQL Server](https://www.microsoft.com/sql-server).

### Prerequisites

- [Git](https://git-scm.com/downloads)
- [Docker Desktop](https://www.docker.com/products/docker-desktop/)

### Setup

1. Clone the repository:

    ```bash
    git clone https://github.com/rheannemcintosh/attention-archive.git
    cd attention-archive
    ```

2. Copy the environment file. `DB_PASSWORD` becomes the database password, so change it if you share your machine:

    ```bash
    cp .env.example .env
    ```

3. Choose where show details come from, by changing one line in `.env`:

    - To try the app without an account, set `TMDB_FAKE=true`. It uses a few built-in shows, such as Severance and The Office.
    - To search for real shows, set `TMDB_TOKEN` to an API Read Access Token from your [TMDB API settings](https://www.themoviedb.org/settings/api).

4. Install the PHP dependencies, using a throwaway container so you don't need PHP on your machine:

    ```bash
    docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html laravelsail/php84-composer:latest composer install --ignore-platform-reqs
    ```

5. Start the app and its database. The first run builds the image, which takes several minutes:

    ```bash
    ./vendor/bin/sail up -d
    ```

6. Create the app key, set up the database and install the frontend dependencies:

    ```bash
    ./vendor/bin/sail artisan key:generate
    ./vendor/bin/sail artisan migrate
    ./vendor/bin/sail npm install
    ```

7. Start the frontend development server, and leave it running:

    ```bash
    ./vendor/bin/sail npm run dev
    ```

The app is at `http://localhost:8000`. Register an account, open **Search for a TV show** and add your first one.

To stop the app, run `./vendor/bin/sail down`. Your data is kept for next time.

### Optional Settings

These are all in `.env`. If another project already uses one of the ports, set a free one before starting the app:

| Variable          | What it sets                                                                                                                                                         |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `TMDB_TOKEN`      | Turns on real show details from [TMDB](https://www.themoviedb.org/). Get an API Read Access Token from your [API settings](https://www.themoviedb.org/settings/api). |
| `TMDB_FAKE`       | Uses a few built-in shows instead of TMDB when `true`, even if there is a token. Ignored in production.                                                              |
| `APP_PORT`        | The app's port, `8000` by default. Change the port in `APP_URL` to match.                                                                                            |
| `VITE_PORT`       | The frontend development server's port, `5173` by default.                                                                                                           |
| `FORWARD_DB_PORT` | The port for connecting a database client to SQL Server, `1433` by default.                                                                                          |

### Running the Tests

The tests need the app running and the frontend built. If the frontend development server is running, stop it with Ctrl+C first, then build:

```bash
./vendor/bin/sail npm run build
```

Check the PHP code style with [Pint](https://laravel.com/docs/13.x/pint) and its types with [Larastan](https://github.com/larastan/larastan), then run the [Pest](https://pestphp.com/) tests. They use their own database, so your data is safe:

```bash
./vendor/bin/sail composer test
```

Check the frontend's formatting, code style and types:

```bash
./vendor/bin/sail npm run check
./vendor/bin/sail npm run types:check
```

## License

Copyright © 2026 Rheanne McIntosh. All rights reserved. This repository is public to view, but no licence is granted to use, copy, modify or distribute the code.
