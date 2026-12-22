import { swipeNav } from './Swipe';

export default (count, gridView) => ({
    count: count,
    gridView: gridView,
    ...swipeNav(),

    show(id){
        this.count = id;
        this.gridView = false;
    },
});
