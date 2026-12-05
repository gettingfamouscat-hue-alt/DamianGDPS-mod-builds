#pragma once
#include <algorithm>
#include <functional>
#include <vector>
#include <unordered_map>

inline bool supportsNameSorting(int type, bool levels) {
    return levels && (type == 0 || type == 1 || type == 2 || type == 4);
}

struct NameResults {
    static constexpr int pageSize = 10;
    std::vector<int> ids;
    int page = 0;
    bool more = true;
    int order = 1; // 0: server order, 1: newest, 2: most liked, 3: most disliked.
    std::unordered_map<int,int> scores;
    void sort() {
        if(order==0)return;
        std::sort(ids.begin(),ids.end(),[&](int a,int b){
            if((order==2||order==3)&&scores.at(a)!=scores.at(b))
                return order==2?scores.at(a)>scores.at(b):scores.at(a)<scores.at(b);
            return a>b;
        });
    }
    bool add(int id,int score=0) {
        if(id<=0)return false;
        auto old=scores.find(id);
        if(old!=scores.end()&&old->second==score)return false;
        if(old==scores.end())ids.push_back(id);
        scores[id]=score;sort();return true;
    }
    bool needsMore() const { return more && static_cast<int>(ids.size()) < (page + 1) * pageSize; }
    bool canNext() const { return more || static_cast<int>(ids.size()) > (page + 1) * pageSize; }
    void next() { if (static_cast<int>(ids.size()) >= (page + 1) * pageSize) ++page; }
    void previous() { page = std::max(0, page - 1); }
    void clamp() { page = std::min(page, ids.empty() ? 0 : static_cast<int>((ids.size() - 1) / pageSize)); }
};
