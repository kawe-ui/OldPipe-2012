# OldPipe-2012
**OldPipe** - is a 2012 Cosmic Panda (YouTube 2012) Frontend project that is built using the InnerTube API, and also uses `yt-dlp`, `ffmpeg`, proxy with router and a lot of other stuff

![OldPipe logo](assets/logo/OldPipe.png)

## Requirements

* **XAMPP** (Apache + PHP 8.5.8 because oldpipe won't run without php 8.5.8)
* **Fiddler Classic**
* **Dependencies:** `yt-dlp`, `ffmpeg`, and proxy / InnerTube configuration (as used in your setup)

## Installation

First method: You need to download xampp and fiddler. (and it's best to download php 8.5.8 yourself from the official websites) 

Second method: To install it, you need to put the oldpipe source code in the htdocs folder, and then in Fiddler Classic, u need to go on the tools, options, and u should turn the 3 options, and also you should set up the protocol shown in the screenshot.

### <img width="997" height="452" alt="image" src="https://github.com/user-attachments/assets/c9d6dafc-fd70-46c7-8967-31b4a2cebed5" /> ###
### <img width="1513" height="755" alt="Снимок экрана 2026-09-12 185516" src="https://github.com/user-attachments/assets/a840972b-81c6-450f-99b5-f2e7940c0517" /> ###

# Example rule structure (verify against your setup):
 - Match:    REGEX:^https://www.youtube.com/(.*)
 - Action:   http://127.0.0.1/$1

If you want to report a bug, please report bugs on this link. (https://github.com/kawe-ui/OldPipe-2012/issues)
