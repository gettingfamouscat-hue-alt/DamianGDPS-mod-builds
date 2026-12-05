# Recent Name Filter

Open Recent and press **Name filter**. Matches contain your text anywhere in the title, ignoring English letter case. Clear restores the ordinary Recent tab.

Matching levels from multiple Recent pages are collected into normal result pages, newest level ID first. Raw Recent pages load in the background, without jumping the displayed list between pages. Next loads older matches; Previous shows already collected newer matches. A partial results page fills before another page is created.

Each action checks up to 50 raw Recent pages, stopping earlier when a full result page is ready. If fewer matches are found, Next continues farther back. Stop pauses fetching. This searches the Recent feed available through GD, rather than claiming to index every level ever uploaded. The last filter is remembered. Other search tabs are unchanged.

Matches appear immediately as each response arrives; the list keeps its scroll position while more matches are added. Cached pages are processed without a request delay. Network requests are paced at no more than two starts per second.
