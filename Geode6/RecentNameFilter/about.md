# Recent Name Filter

Recent has **Name filter** and **Sort** buttons. Normal level searches also have **Sort**. The choices are Default, Newest first, Most liked first, and Most disliked first.

Name matching includes text anywhere in the title and ignores English letter case. Text filters use GD's name search to find older matching titles directly instead of scanning unrelated recent uploads. Numeric-only name filters use the Recent feed, because GD interprets a numeric search as a level ID. Clear restores the ordinary Recent feed while keeping the selected like sort.

Matches appear as soon as each response arrives, including partial pages. Multiple responses are combined into ordinary result pages. More results load in the background without visibly switching through raw pages. The list keeps its scroll position as results arrive. Next and Previous can browse already loaded pages while the search continues. Stop pauses further requests.

Like sorting uses GD's net like score: Most disliked puts the lowest, most negative scores first; Most liked puts the highest scores first. Sorting applies to the results loaded so far, rather than claiming to rank every uploaded level. Newest uses descending level ID. Up to 50 response pages are fetched per batch; Next continues loading more when needed. Cached pages have no request delay; network request starts are limited to two per second.

The saved name filter applies to Recent only. Sort choices are remembered separately for Recent and normal search. Other tabs are unchanged. Compatible with GD 2.2091 / Geode 6.

Sort is also available on GD's normal Most Liked and Downloaded search routes, including searches opened with no text. Player and list searches are excluded.
